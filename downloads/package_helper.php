<?php
/**
 * downloads/package_helper.php
 * Validates downloadable mobile packages (APK, AAB, MobileConfig) so stub or
 * uncompiled placeholder files are never served to users as installable apps.
 */

declare(strict_types=1);

if (!function_exists('ksr_format_bytes')) {
    function ksr_format_bytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}

if (!function_exists('ksr_external_download_url')) {
    function ksr_external_download_url(string $envKey): string
    {
        $val = getenv($envKey);
        if (($val === false || $val === '') && isset($_ENV[$envKey])) {
            $val = (string) $_ENV[$envKey];
        }
        if (($val === false || $val === '') && isset($_SERVER[$envKey])) {
            $val = (string) $_SERVER[$envKey];
        }
        $val = trim((string) $val);
        if ($val === '') {
            return '';
        }
        if (preg_match('#^https?://[^\s<>"\']+$#i', $val) || (strpos($val, '/') === 0 && strpos($val, '//') !== 0)) {
            return $val;
        }
        return '';
    }
}

if (!function_exists('ksr_has_apk_signing_block')) {
    /**
     * Checks for APK Signing Scheme v2/v3 magic ("APK Sig Block 42") immediately
     * preceding the ZIP Central Directory offset read from EOCD.
     */
    function ksr_has_apk_signing_block(string $path, int $fileSize): bool
    {
        if ($fileSize < 64) {
            return false;
        }
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        try {
            $tailLen = min($fileSize, 65557);
            if (@fseek($fh, $fileSize - $tailLen) !== 0) {
                return false;
            }
            $tail = @fread($fh, $tailLen);
            if (!is_string($tail) || $tail === '') {
                return false;
            }
            $eocdPos = strrpos($tail, "\x50\x4b\x05\x06");
            if ($eocdPos === false || ($eocdPos + 22) > strlen($tail)) {
                return false;
            }
            $cdOffsetData = @unpack('Vcd_offset', substr($tail, $eocdPos + 16, 4));
            if (!$cdOffsetData || !isset($cdOffsetData['cd_offset'])) {
                return false;
            }
            $cdOffset = (int) $cdOffsetData['cd_offset'];
            if ($cdOffset < 40 || $cdOffset > $fileSize) {
                return false;
            }
            if (@fseek($fh, $cdOffset - 16) !== 0) {
                return false;
            }
            $magic = @fread($fh, 16);
            return $magic === 'APK Sig Block 42';
        } finally {
            @fclose($fh);
        }
    }
}

if (!function_exists('ksr_validate_android_apk')) {
    /**
     * Verifies that an .apk file is a compiled & signed Android package:
     * - ZIP magic header
     * - Compiled binary AndroidManifest.xml (AXML RES_XML_TYPE 0x0003, not plain text XML)
     * - classes.dex and resources.arsc present
     * - Signed with JAR v1 (META-INF/*.SF + CERT) or APK Signature Scheme v2/v3
     *
     * @return array{valid:bool,reason:string,size:int,sha256:string}
     */
    function ksr_validate_android_apk(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['valid' => false, 'reason' => 'APK file not present', 'size' => 0, 'sha256' => ''];
        }
        $size = (int) @filesize($path);
        if ($size < 65536) {
            return ['valid' => false, 'reason' => 'APK file is too small to be a compiled package', 'size' => $size, 'sha256' => ''];
        }

        $fh = @fopen($path, 'rb');
        $head = $fh ? @fread($fh, 4) : '';
        if ($fh) {
            @fclose($fh);
        }
        if ($head !== "\x50\x4b\x03\x04") {
            return ['valid' => false, 'reason' => 'File is not a valid ZIP/APK container', 'size' => $size, 'sha256' => ''];
        }

        if (!class_exists('ZipArchive')) {
            return ['valid' => false, 'reason' => 'PHP ZipArchive extension unavailable for APK verification', 'size' => $size, 'sha256' => ''];
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return ['valid' => false, 'reason' => 'Corrupt ZIP central directory', 'size' => $size, 'sha256' => ''];
        }

        try {
            $manifest = $zip->getFromName('AndroidManifest.xml');
            if (!is_string($manifest) || strlen($manifest) < 8) {
                return ['valid' => false, 'reason' => 'Missing AndroidManifest.xml', 'size' => $size, 'sha256' => ''];
            }
            $trimmed = ltrim($manifest);
            if (strpos($trimmed, '<?xml') === 0 || strpos($trimmed, '<manifest') === 0 || substr($manifest, 0, 2) !== "\x03\x00") {
                return ['valid' => false, 'reason' => 'AndroidManifest.xml is uncompiled plain text instead of binary AXML', 'size' => $size, 'sha256' => ''];
            }
            if ($zip->locateName('classes.dex') === false) {
                return ['valid' => false, 'reason' => 'Missing compiled Dalvik bytecode (classes.dex)', 'size' => $size, 'sha256' => ''];
            }
            if ($zip->locateName('resources.arsc') === false) {
                return ['valid' => false, 'reason' => 'Missing compiled resource table (resources.arsc)', 'size' => $size, 'sha256' => ''];
            }

            $hasSf = false;
            $hasCert = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) $zip->getNameIndex($i);
                if (preg_match('#^META-INF/[^/]+\.SF$#i', $entryName)) {
                    $hasSf = true;
                } elseif (preg_match('#^META-INF/[^/]+\.(RSA|DSA|EC)$#i', $entryName)) {
                    $hasCert = true;
                }
            }
            $hasV1Sig = ($hasSf && $hasCert);
            $hasV2Sig = ksr_has_apk_signing_block($path, $size);

            if (!$hasV1Sig && !$hasV2Sig) {
                return ['valid' => false, 'reason' => 'APK is unsigned (no v1/v2/v3 signature found)', 'size' => $size, 'sha256' => ''];
            }

            $sha = (string) (@hash_file('sha256', $path) ?: '');
            return ['valid' => true, 'reason' => 'Valid compiled and signed APK', 'size' => $size, 'sha256' => $sha];
        } finally {
            $zip->close();
        }
    }
}

if (!function_exists('ksr_validate_android_aab')) {
    /**
     * Verifies that an .aab file is an Android App Bundle (BundleConfig.pb + base/manifest/AndroidManifest.xml).
     *
     * @return array{valid:bool,reason:string,size:int,sha256:string}
     */
    function ksr_validate_android_aab(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['valid' => false, 'reason' => 'AAB file not present', 'size' => 0, 'sha256' => ''];
        }
        $size = (int) @filesize($path);
        if ($size < 65536) {
            return ['valid' => false, 'reason' => 'AAB file is too small to be a valid App Bundle', 'size' => $size, 'sha256' => ''];
        }
        if (!class_exists('ZipArchive')) {
            return ['valid' => false, 'reason' => 'PHP ZipArchive extension unavailable for AAB verification', 'size' => $size, 'sha256' => ''];
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return ['valid' => false, 'reason' => 'Corrupt AAB archive', 'size' => $size, 'sha256' => ''];
        }
        try {
            if ($zip->locateName('BundleConfig.pb') === false || $zip->locateName('base/manifest/AndroidManifest.xml') === false) {
                return ['valid' => false, 'reason' => 'Missing BundleConfig.pb or base/manifest/AndroidManifest.xml', 'size' => $size, 'sha256' => ''];
            }
            $sha = (string) (@hash_file('sha256', $path) ?: '');
            return ['valid' => true, 'reason' => 'Valid Android App Bundle', 'size' => $size, 'sha256' => $sha];
        } finally {
            $zip->close();
        }
    }
}

if (!function_exists('ksr_validate_ios_mobileconfig')) {
    /**
     * @return array{valid:bool,reason:string,size:int,sha256:string}
     */
    function ksr_validate_ios_mobileconfig(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['valid' => false, 'reason' => 'MobileConfig profile not found', 'size' => 0, 'sha256' => ''];
        }
        $size = (int) @filesize($path);
        if ($size < 256) {
            return ['valid' => false, 'reason' => 'MobileConfig profile is unexpectedly small', 'size' => $size, 'sha256' => ''];
        }
        $fh = @fopen($path, 'rb');
        $head = $fh ? (string) @fread($fh, 2048) : '';
        if ($fh) {
            @fclose($fh);
        }
        if (strpos($head, '<?xml') === false || strpos($head, '<plist') === false || strpos($head, 'PayloadContent') === false) {
            return ['valid' => false, 'reason' => 'Invalid Apple MobileConfig plist format', 'size' => $size, 'sha256' => ''];
        }
        $sha = (string) (@hash_file('sha256', $path) ?: '');
        return ['valid' => true, 'reason' => 'Valid Apple WebClip MobileConfig', 'size' => $size, 'sha256' => $sha];
    }
}

if (!function_exists('ksr_get_download_package_info')) {
    /**
     * Returns unified metadata and availability for apk, aab, and mobileconfig packages.
     */
    function ksr_get_download_package_info(string $baseDir = __DIR__): array
    {
        $apkPath = $baseDir . '/ksr-guru-ji.apk';
        $aabPath = $baseDir . '/ksr-guru-ji.aab';
        $iosPath = $baseDir . '/ksr-guru-ji.mobileconfig';

        $apkExt = ksr_external_download_url('KSR_APK_DOWNLOAD_URL');
        $aabExt = ksr_external_download_url('KSR_AAB_DOWNLOAD_URL');
        $iosExt = ksr_external_download_url('KSR_IOS_PROFILE_URL');

        $apkCheck = ksr_validate_android_apk($apkPath);
        $aabCheck = ksr_validate_android_aab($aabPath);
        $iosCheck = ksr_validate_ios_mobileconfig($iosPath);

        $apkAvail = $apkCheck['valid'] || ($apkExt !== '');
        $aabAvail = $aabCheck['valid'] || ($aabExt !== '');
        $iosAvail = $iosCheck['valid'] || ($iosExt !== '');

        return [
            'apk' => [
                'path'         => $apkPath,
                'name'         => 'KSR-Guru-Ji-v3.0.apk',
                'mime'         => 'application/vnd.android.package-archive',
                'valid'        => $apkCheck['valid'],
                'available'    => $apkAvail,
                'external_url' => $apkExt,
                'href'         => $apkExt !== '' ? $apkExt : '/downloads/ksr-guru-ji.apk',
                'size'         => $apkCheck['size'],
                'size_label'   => $apkCheck['valid'] ? ksr_format_bytes($apkCheck['size']) : ($apkExt !== '' ? 'External Release' : 'Pending Build'),
                'sha256'       => $apkCheck['valid'] ? $apkCheck['sha256'] : '',
                'reason'       => $apkCheck['reason'],
            ],
            'aab' => [
                'path'         => $aabPath,
                'name'         => 'KSR-Guru-Ji-v3.0.aab',
                'mime'         => 'application/octet-stream',
                'valid'        => $aabCheck['valid'],
                'available'    => $aabAvail,
                'external_url' => $aabExt,
                'href'         => $aabExt !== '' ? $aabExt : '/downloads/ksr-guru-ji.aab',
                'size'         => $aabCheck['size'],
                'size_label'   => $aabCheck['valid'] ? ksr_format_bytes($aabCheck['size']) : ($aabExt !== '' ? 'External Release' : 'Pending Build'),
                'sha256'       => $aabCheck['valid'] ? $aabCheck['sha256'] : '',
                'reason'       => $aabCheck['reason'],
            ],
            'mobileconfig' => [
                'path'         => $iosPath,
                'name'         => 'KSR-Guru-Ji.mobileconfig',
                'mime'         => 'application/x-apple-aspen-config',
                'valid'        => $iosCheck['valid'],
                'available'    => $iosAvail,
                'external_url' => $iosExt,
                'href'         => $iosExt !== '' ? $iosExt : '/downloads/download.php?file=mobileconfig',
                'size'         => $iosCheck['size'],
                'size_label'   => $iosCheck['valid'] ? ksr_format_bytes($iosCheck['size']) : 'Pending',
                'sha256'       => $iosCheck['valid'] ? $iosCheck['sha256'] : '',
                'reason'       => $iosCheck['reason'],
            ],
        ];
    }
}
