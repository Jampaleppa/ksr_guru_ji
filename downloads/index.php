<?php
// ============================================================
// downloads/index.php — KSR Guru Ji App Downloads Center
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/package_helper.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$dlPackages = ksr_get_download_package_info(__DIR__);
$apkPkg = $dlPackages['apk'];
$aabPkg = $dlPackages['aab'];
$iosPkg = $dlPackages['mobileconfig'];

$apkAvailable = !empty($apkPkg['available']);
$aabAvailable = !empty($aabPkg['available']);
$iosAvailable = !empty($iosPkg['available']);

$apkSize = $apkPkg['size_label'];
$aabSize = $aabPkg['size_label'];
$iosSize = $iosPkg['size_label'];
$apkSha  = $apkPkg['sha256'] !== '' ? $apkPkg['sha256'] : 'Pending verified signed Android APK release build.';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5, user-scalable=yes" />
    <title>Download KSR Guru Ji App (APK, AAB & iOS) — ನಮ್ಮ ಅಂಗಡಿ</title>
    <meta name="description" content="Download the official KSR Guru Ji app for Android (.apk & .aab) and iOS. Fast grocery, medicine and parcel delivery in Gajendragad." />

    <link rel="manifest" href="/manifest.json" />
    <meta name="theme-color" content="#0f7b3a" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />

    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png" />
    <link rel="apple-touch-icon" href="/icon-192.png" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/index.css?v=2.0" />
    <link rel="stylesheet" href="/mobile-app.css?v=3.0" />

    <style>
        .dl-hero {
            background: linear-gradient(135deg, #0f7b3a 0%, #1ea85a 60%, #0a5e2c 100%);
            color: #ffffff;
            padding: 50px 20px 70px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .dl-hero-icon {
            width: 90px;
            height: 90px;
            border-radius: 22px;
            object-fit: contain;
            margin: 0 auto 16px;
            background: #ffffff;
            padding: 6px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
            display: block;
        }

        .dl-hero h1 {
            font-size: 2.1rem;
            font-weight: 800;
            margin-bottom: 8px;
            letter-spacing: -0.5px;
        }

        .dl-hero p {
            font-size: 0.95rem;
            opacity: 0.92;
            max-width: 580px;
            margin: 0 auto 14px;
        }

        .dl-badge-bar {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
            background: rgba(255, 255, 255, 0.15);
            padding: 6px 18px;
            border-radius: 50px;
            font-size: 0.82rem;
            font-weight: 600;
        }

        .dl-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
            gap: 22px;
            margin: -35px auto 40px;
            max-width: 1100px;
            padding: 0 16px;
            position: relative;
            z-index: 2;
        }

        .dl-box {
            background: #ffffff;
            border: 1px solid rgba(15, 123, 58, 0.12);
            border-radius: 20px;
            padding: 26px 22px;
            box-shadow: 0 8px 30px rgba(15, 123, 58, 0.08);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .dl-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 40px rgba(15, 123, 58, 0.16);
        }

        .dl-box-header {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 14px;
        }

        .dl-box-icon {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            flex-shrink: 0;
        }

        .dl-icon-android {
            background: #e8f5e9;
            color: #0f7b3a;
        }

        .dl-icon-apple {
            background: #f1f5f9;
            color: #1e293b;
        }

        .dl-icon-pwa {
            background: #fef3c7;
            color: #d97706;
        }

        .dl-icon-bundle {
            background: #ede9fe;
            color: #6d28d9;
        }

        .dl-box-title h3 {
            font-size: 1.15rem;
            font-weight: 800;
            color: #122116;
            margin-bottom: 2px;
        }

        .dl-box-title span {
            font-size: 0.75rem;
            color: #5e6f63;
            font-weight: 600;
        }

        .dl-meta-list {
            margin: 14px 0 20px;
            padding: 0;
            list-style: none;
            font-size: 0.82rem;
            color: #4b5563;
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .dl-meta-list li {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .dl-meta-list li i {
            color: #0f7b3a;
            width: 16px;
        }

        .dl-action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            background: linear-gradient(135deg, #0f7b3a, #1ea85a);
            color: #ffffff !important;
            padding: 12px 20px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 0.92rem;
            text-decoration: none;
            transition: all 0.2s;
            box-shadow: 0 4px 14px rgba(15, 123, 58, 0.25);
            border: none;
            cursor: pointer;
            width: 100%;
        }

        .dl-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(15, 123, 58, 0.35);
        }

        .dl-action-btn.secondary {
            background: #ffffff;
            color: #0f7b3a !important;
            border: 2px solid #0f7b3a;
            box-shadow: none;
            margin-top: 8px;
        }

        .dl-action-btn.secondary:hover {
            background: #f0fdf4;
        }

        .info-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 24px;
            max-width: 1100px;
            margin: 0 auto 40px;
        }

        .info-card h4 {
            font-size: 1.1rem;
            font-weight: 700;
            color: #122116;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .steps-flex {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-top: 14px;
        }

        .step-col {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
        }

        .step-col strong {
            display: block;
            font-size: 0.9rem;
            color: #0f7b3a;
            margin-bottom: 6px;
        }

        .step-col p {
            font-size: 0.8rem;
            color: #64748b;
            line-height: 1.5;
            margin: 0;
        }

        .checksum-box {
            margin-top: 18px;
            background: #0f172a;
            color: #cbd5e1;
            padding: 14px 18px;
            border-radius: 10px;
            font-family: monospace;
            font-size: 0.76rem;
            word-break: break-all;
        }
    </style>
</head>

<body>

    <?php require_once __DIR__ . '/../global-header.php'; ?>

    <!-- HERO -->
    <section class="dl-hero">
        <img src="/company_logo.jpg" alt="KSR Guru Ji" class="dl-hero-icon" />
        <h1>Download KSR Guru Ji App</h1>
        <p>Get the complete shopping experience right on your phone. Order groceries, vegetables, bakery items, medicines & courier parcels anytime!</p>
        <div class="dl-badge-bar">
            <span><i class="fab fa-android"></i> Android APK</span> &bull;
            <span><i class="fab fa-google-play"></i> AAB Bundle</span> &bull;
            <span><i class="fab fa-apple"></i> iOS Profile</span> &bull;
            <span><i class="fas fa-globe"></i> PWA App</span>
        </div>
    </section>

    <!-- DOWNLOAD GRID -->
    <div class="dl-grid">

        <!-- 1. Android APK -->
        <div class="dl-box">
            <div>
                <div class="dl-box-header">
                    <div class="dl-box-icon dl-icon-android"><i class="fab fa-android"></i></div>
                    <div class="dl-box-title">
                        <h3>Android APK File</h3>
                        <span><?= $apkAvailable ? ('Direct Installer &bull; ' . htmlspecialchars($apkSize, ENT_QUOTES, 'UTF-8')) : 'Status &bull; Signed Build Pending' ?></span>
                    </div>
                </div>
                <?php if ($apkAvailable): ?>
                    <p style="font-size:0.83rem;color:#4b5563;line-height:1.5;">Install directly on any Android smartphone without needing Google Play Store. Full access to the storefront and instant updates.</p>
                    <ul class="dl-meta-list">
                        <li><i class="fas fa-check-circle"></i> Package: <code>com.ksrguruji.app</code></li>
                        <li><i class="fas fa-check-circle"></i> Version: 3.0.0 (Build 300)</li>
                        <li><i class="fas fa-check-circle"></i> Requires: Android 7.0 or higher</li>
                        <li><i class="fas fa-check-circle"></i> Signed Release Package</li>
                    </ul>
                <?php else: ?>
                    <p style="font-size:0.83rem;color:#4b5563;line-height:1.5;">Direct APK download is paused while a signed Android release package is prepared so devices do not encounter package-parsing errors. Use <strong>Instant PWA App</strong> to install right now.</p>
                    <ul class="dl-meta-list">
                        <li><i class="fas fa-clock" style="color:#d97706;"></i> Direct APK: Pending signed release</li>
                        <li><i class="fas fa-check-circle"></i> Instant PWA works today on Android Chrome</li>
                    </ul>
                <?php endif; ?>
            </div>
            <div>
                <?php if ($apkAvailable): ?>
                    <a href="<?= htmlspecialchars($apkPkg['href'], ENT_QUOTES, 'UTF-8') ?>" download="KSR-Guru-Ji-v3.0.apk" class="dl-action-btn">
                        <i class="fas fa-download"></i> Download APK File
                    </a>
                    <a href="#install-guide" class="dl-action-btn secondary">
                        <i class="fas fa-book-open"></i> How to Install
                    </a>
                <?php else: ?>
                    <button type="button" class="dl-action-btn" disabled style="opacity:0.6;cursor:not-allowed;">
                        <i class="fas fa-clock"></i> Signed APK Coming Soon
                    </button>
                    <a href="/download-app.php#android-steps" class="dl-action-btn secondary">
                        <i class="fab fa-android"></i> Install via Chrome PWA
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- 2. Android App Bundle (AAB) -->
        <div class="dl-box">
            <div>
                <div class="dl-box-header">
                    <div class="dl-box-icon dl-icon-bundle"><i class="fab fa-google-play"></i></div>
                    <div class="dl-box-title">
                        <h3>Android AAB Bundle</h3>
                        <span><?= $aabAvailable ? ('Play Store Package &bull; ' . htmlspecialchars($aabSize, ENT_QUOTES, 'UTF-8')) : 'Status &bull; Play Bundle Pending' ?></span>
                    </div>
                </div>
                <p style="font-size:0.83rem;color:#4b5563;line-height:1.5;">Android App Bundle (.aab) format used for Google Play Console publication and multi-device delivery.</p>
                <ul class="dl-meta-list">
                    <li><i class="fas fa-check-circle"></i> Package ID: <code>com.ksrguruji.app</code></li>
                    <?php if ($aabAvailable): ?>
                        <li><i class="fas fa-check-circle"></i> Play Store Publishing Ready</li>
                        <li><i class="fas fa-check-circle"></i> Signed Release Bundle</li>
                    <?php else: ?>
                        <li><i class="fas fa-clock" style="color:#d97706;"></i> Release bundle pending compilation &amp; signing</li>
                    <?php endif; ?>
                </ul>
            </div>
            <div>
                <?php if ($aabAvailable): ?>
                    <a href="<?= htmlspecialchars($aabPkg['href'], ENT_QUOTES, 'UTF-8') ?>" download="KSR-Guru-Ji-v3.0.aab" class="dl-action-btn">
                        <i class="fas fa-file-archive"></i> Download AAB Bundle
                    </a>
                <?php else: ?>
                    <button type="button" class="dl-action-btn" disabled style="opacity:0.6;cursor:not-allowed;">
                        <i class="fas fa-clock"></i> AAB Bundle Pending
                    </button>
                <?php endif; ?>
                <a href="#install-guide" class="dl-action-btn secondary">
                    <i class="fas fa-circle-info"></i> View Install Options
                </a>
            </div>
        </div>

        <!-- 3. iOS Config Profile (Apple WebClip) -->
        <div class="dl-box">
            <div>
                <div class="dl-box-header">
                    <div class="dl-box-icon dl-icon-apple"><i class="fab fa-apple"></i></div>
                    <div class="dl-box-title">
                        <h3>Apple iOS Profile</h3>
                        <span>iPhone &amp; iPad &bull; <?= $iosSize ?></span>
                    </div>
                </div>
                <p style="font-size:0.83rem;color:#4b5563;line-height:1.5;">Apple configuration profile (.mobileconfig) that installs the KSR Guru Ji WebClip app icon directly on your iPhone or iPad home screen.</p>
                <ul class="dl-meta-list">
                    <li><i class="fas fa-check-circle"></i> Native Apple WebClip Profile</li>
                    <li><i class="fas fa-check-circle"></i> Full-screen app mode (no browser bar)</li>
                    <li><i class="fas fa-check-circle"></i> Retina display high-res icon</li>
                    <li><i class="fas fa-check-circle"></i> Compatible with all iOS 14.0+</li>
                </ul>
            </div>
            <div>
                <a href="/downloads/download.php?file=mobileconfig" class="dl-action-btn">
                    <i class="fab fa-apple"></i> Install on iPhone / iPad
                </a>
                <a href="javascript:void(0)" onclick="alert('On iPhone:\n1. Tap Install on iPhone\n2. Tap Allow in Safari\n3. Go to Settings -> Profile Downloaded -> Tap Install\nDone!')" class="dl-action-btn secondary">
                    <i class="fas fa-question-circle"></i> iOS Setup Steps
                </a>
            </div>
        </div>

        <!-- 4. PWA Instant Install -->
        <div class="dl-box">
            <div>
                <div class="dl-box-header">
                    <div class="dl-box-icon dl-icon-pwa"><i class="fas fa-bolt"></i></div>
                    <div class="dl-box-title">
                        <h3>Instant PWA App</h3>
                        <span>Browser-based &bull; Zero Storage</span>
                    </div>
                </div>
                <p style="font-size:0.83rem;color:#4b5563;line-height:1.5;">Progressive Web App that installs right from your Chrome, Edge, Safari, or Samsung Internet browser. Updates automatically!</p>
                <ul class="dl-meta-list">
                    <li><i class="fas fa-check-circle"></i> Works offline with Service Worker</li>
                    <li><i class="fas fa-check-circle"></i> Instant installation in 3 seconds</li>
                    <li><i class="fas fa-check-circle"></i> Always runs the latest version</li>
                    <li><i class="fas fa-check-circle"></i> Push notification support</li>
                </ul>
            </div>
            <div>
                <button id="pwaDirectInstallBtn" class="dl-action-btn">
                    <i class="fas fa-plus-circle"></i> Install PWA Now
                </button>
                <a href="/index.php" class="dl-action-btn secondary">
                    <i class="fas fa-store"></i> Open Web Shop
                </a>
            </div>
        </div>

        <!-- 5. Open / Share App Download Link on Mobile -->
        <div class="dl-box" style="grid-column: 1 / -1; max-width: 640px; margin: 0 auto; width: 100%; text-align: center;">
            <div>
                <div class="dl-box-header" style="justify-content: center;">
                    <div class="dl-box-icon dl-icon-android"><i class="fas fa-mobile-screen"></i></div>
                    <div class="dl-box-title" style="text-align: left;">
                        <h3>Open on Your Phone</h3>
                        <span>ಮೊಬೈಲ್‌ನಲ್ಲಿ ಆ್ಯಪ್ ಲಿಂಕ್ ತೆರೆಯಿರಿ</span>
                    </div>
                </div>
                <p style="font-size:0.85rem;color:#4b5563;line-height:1.5;margin-bottom:14px;">Open <strong>download-app.php</strong> in Chrome (Android) or Safari (iPhone/iPad) to install KSR Guru Ji to your Home Screen in seconds.</p>
                <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:center;">
                    <button type="button" id="copyAppLinkBtn" class="dl-action-btn" style="width:auto;padding:11px 22px;margin:0;">
                        <i class="fas fa-link"></i> Copy App Link
                    </button>
                    <a href="/download-app.php" class="dl-action-btn secondary" style="width:auto;padding:11px 22px;margin:0;">
                        <i class="fas fa-mobile-screen"></i> Guided Setup
                    </a>
                </div>
                <div id="copyAppLinkStatus" style="font-size:0.78rem;color:#0f7b3a;font-weight:600;margin-top:10px;min-height:18px;"></div>
            </div>
        </div>

    </div>

    <!-- INSTALL GUIDE SECTION -->
    <div class="container" id="install-guide">
        <div class="info-card">
            <h4><i class="fas fa-circle-info" style="color:#0f7b3a;"></i> How to Install KSR Guru Ji on Your Phone</h4>
            <div class="steps-flex">
                <div class="step-col">
                    <strong>Step 1: Open in Browser</strong>
                    <p>Open KSR Guru Ji in <strong>Google Chrome</strong> (Android) or <strong>Safari</strong> (iPhone / iPad).</p>
                </div>
                <div class="step-col">
                    <strong>Step 2: Install App / PWA</strong>
                    <p>Tap <strong>Install PWA Now</strong> above, or tap your browser menu and choose <strong>Add to Home screen</strong>.</p>
                </div>
                <div class="step-col">
                    <strong>Step 3: Direct APK (When Signed Build Is Live)</strong>
                    <p>When a verified signed <code>.apk</code> release is published, the APK button enables automatically with SHA-256 verification below.</p>
                </div>
                <div class="step-col">
                    <strong>Step 4: Launch from Home Screen</strong>
                    <p>Open the KSR Guru Ji icon from your Home Screen anytime for full-screen shopping and order tracking.</p>
                </div>
            </div>

            <div class="checksum-box">
                <strong>SHA-256 Checksum (APK Verification):</strong><br />
                <?= htmlspecialchars($apkSha, ENT_QUOTES, 'UTF-8') ?>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../user-footer.php'; ?>

    <script>
        let _deferredPwaPrompt = null;
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            _deferredPwaPrompt = e;
        });

        document.getElementById('pwaDirectInstallBtn')?.addEventListener('click', async function() {
            const pwaBtn = document.getElementById('pwaInstallBtn');
            if (_deferredPwaPrompt) {
                _deferredPwaPrompt.prompt();
                const {
                    outcome
                } = await _deferredPwaPrompt.userChoice;
                if (outcome === 'accepted') {
                    this.innerHTML = '<i class="fas fa-check-circle"></i> App Installed!';
                }
                _deferredPwaPrompt = null;
            } else if (pwaBtn) {
                pwaBtn.click();
            } else {
                const guide = document.getElementById('install-guide');
                if (guide) guide.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });

        document.getElementById('copyAppLinkBtn')?.addEventListener('click', async function() {
            const url = window.location.origin + '/download-app.php';
            const statusEl = document.getElementById('copyAppLinkStatus');
            try {
                if (navigator.share) {
                    await navigator.share({
                        title: 'KSR Guru Ji App',
                        url
                    });
                    if (statusEl) statusEl.textContent = 'Shared app install link!';
                    return;
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(url);
                    if (statusEl) statusEl.textContent = 'Copied: ' + url;
                    return;
                }
            } catch (err) {
                // User cancelled share or clipboard unavailable; fall back to displaying link
            }
            if (statusEl) statusEl.textContent = 'Open on phone: ' + url;
        });
    </script>

</body>

</html>