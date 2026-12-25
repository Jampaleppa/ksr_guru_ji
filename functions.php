<?php
// ============================================================
// functions.php - Database helper functions
// ============================================================

require_once 'config.php';
require_once __DIR__ . '/includes/category_image_helpers.php';

if (!function_exists('getFallbackCategories')) {
    /**
     * Fallback category data when database is unavailable
     */
    function getFallbackCategories(): array
    {
        return [
            ['id' => '1',  'name' => 'Air Fresheners',           'slug' => 'air-fresheners',       'kn_name' => 'ಏರ್ ಫ್ರೆಶ್ನರ್',           'icon' => 'fa-wind'],
            ['id' => '2',  'name' => 'Bakery',                   'slug' => 'bakery',                'kn_name' => 'ಬೇಕರಿ',                     'icon' => 'fa-bread-slice'],
            ['id' => '3',  'name' => 'Bath & Body',              'slug' => 'bath-body',             'kn_name' => 'ಸ್ನಾನ ಮತ್ತು ದೇಹ',          'icon' => 'fa-bath'],
            ['id' => '4',  'name' => 'Cleaning Products',        'slug' => 'cleaning-products',     'kn_name' => 'ಶುಚಿಗೊಳಿಸುವ ಸರಬರಾಜು',     'icon' => 'fa-soap'],
            ['id' => '5',  'name' => 'Cold Drinks & Beverages',  'slug' => 'cold-drinks',           'kn_name' => 'ಪಾನೀಯಗಳು',                 'icon' => 'fa-mug-hot'],
            ['id' => '6',  'name' => 'Cooking Oil',              'slug' => 'cooking-oil',           'kn_name' => 'ಅಡುಗೆ ಎಣ್ಣೆ',              'icon' => 'fa-oil-can'],
            ['id' => '7',  'name' => 'Dairy Products',           'slug' => 'dairy',                 'kn_name' => 'ಡೈರಿ',                      'icon' => 'fa-cheese'],
            ['id' => '8',  'name' => 'Dishwash Products',        'slug' => 'dishwash',              'kn_name' => 'ಡಿಶ್ವಾಶ್',                  'icon' => 'fa-hand-sparkles'],
            ['id' => '9',  'name' => 'Dry Fruits & Nuts',        'slug' => 'dry-fruits',            'kn_name' => 'ಒಣ ಹಣ್ಣುಗಳು',               'icon' => 'fa-seedling'],
            ['id' => '10', 'name' => 'Grains & Cereals',         'slug' => 'grains-cereals',        'kn_name' => 'ಧಾನ್ಯಗಳು',                 'icon' => 'fa-wheat-alt'],
            ['id' => '11', 'name' => 'Hair Care',                'slug' => 'hair-care',             'kn_name' => 'ಹೇರ್ ಕೇರ್',                'icon' => 'fa-user-tie'],
            ['id' => '12', 'name' => 'Health & Pharmacy',        'slug' => 'health-pharmacy',       'kn_name' => 'ಆರೋಗ್ಯ ಮತ್ತು ಔಷಧ',         'icon' => 'fa-capsules'],
            ['id' => '13', 'name' => 'Home Care',                'slug' => 'home-care',             'kn_name' => 'ಮನೆ ಆರೈಕೆ',                'icon' => 'fa-home'],
            ['id' => '14', 'name' => 'Kitchen Essentials',       'slug' => 'kitchen-essentials',    'kn_name' => 'ಅಡುಗೆ ಸಾಮಾನು',             'icon' => 'fa-utensils'],
            ['id' => '15', 'name' => 'Laundry Products',         'slug' => 'laundry',               'kn_name' => 'ಲಾಂಡ್ರಿ',                  'icon' => 'fa-jug-detergent'],
            ['id' => '16', 'name' => 'Paper Products',           'slug' => 'paper-products',        'kn_name' => 'ಕಾಗದ ಉತ್ಪನ್ನಗಳು',           'icon' => 'fa-scroll'],
            ['id' => '17', 'name' => 'Personal Care',            'slug' => 'personal-care',         'kn_name' => 'ವ್ಯಕ್ತಿಗತ ಆರೈಕೆ',           'icon' => 'fa-spa'],
            ['id' => '18', 'name' => 'Pet Supplies',             'slug' => 'pet-supplies',          'kn_name' => 'ಸಾಕುಪ್ರಾಣಿ ಸಾಮಾನು',         'icon' => 'fa-paw'],
            ['id' => '19', 'name' => 'Pickles & Sauces',         'slug' => 'pickles-sauces',        'kn_name' => 'ಉಪ್ಪಿನಕಾಯಿ ಮತ್ತು ಸಾಸ್',    'icon' => 'fa-jar'],
            ['id' => '20', 'name' => 'Plastic Household Products', 'slug' => 'plastic-household',    'kn_name' => 'ಪ್ಲಾಸ್ಟಿಕ್ ಉತ್ಪನ್ನಗಳು',      'icon' => 'fa-box'],
            ['id' => '21', 'name' => 'Pooja Items',              'slug' => 'pooja-items',           'kn_name' => 'ಪೂಜಾ ಸಾಮಗ್ರಿ',              'icon' => 'fa-om'],
            ['id' => '22', 'name' => 'Ready-to-Eat Foods',       'slug' => 'ready-to-eat',          'kn_name' => 'ತಕ್ಷಣ ತಿನ್ನಬಹುದಾದ ಆಹಾರ',   'icon' => 'fa-bowl-food'],
            ['id' => '23', 'name' => 'Seasonal Items',           'slug' => 'seasonal-items',        'kn_name' => 'ಋತುಮಾನದ ವಸ್ತುಗಳು',          'icon' => 'fa-snowflake'],
            ['id' => '24', 'name' => 'Snacks',                   'slug' => 'snacks',                'kn_name' => 'ಸ್ನ್ಯಾಕ್ಸ್',                'icon' => 'fa-cookie-bite'],
            ['id' => '25', 'name' => 'Spices & Masalas',         'slug' => 'spices-masalas',        'kn_name' => 'ಮಸಾಲೆ ಪದಾರ್ಥಗಳು',           'icon' => 'fa-mortar-pestle'],
            ['id' => '26', 'name' => 'Stationery',               'slug' => 'stationery',            'kn_name' => 'ಸ್ಟೇಷನರಿ',                  'icon' => 'fa-pencil'],
            ['id' => '27', 'name' => 'Vegetables & Fruits',      'slug' => 'vegetables-fruits',     'kn_name' => 'ತರಕಾರಿಗಳು ಮತ್ತು ಹಣ್ಣುಗಳು', 'icon' => 'fa-carrot'],
        ];
    }
}

if (!function_exists('getFallbackMainCategories')) {
    /**
     * Fallback main categories when database is unavailable
     */
    function getFallbackMainCategories(): array
    {
        return [
            ['id' => '1', 'name' => 'Groceries & Staples', 'kn' => 'ದೈನಂದಿನ ದಿನಸಿ', 'emoji' => '🌾', 'sub_ids' => '6,10,27'],
            ['id' => '2', 'name' => 'Cleaning & Household', 'kn' => 'ಮನೆ ಮತ್ತು ಸ್ವಚ್ಛತೆ', 'emoji' => '🧼', 'sub_ids' => '1,4,8,13,15'],
            ['id' => '3', 'name' => 'Bakery & Snacks', 'kn' => 'ಬೇಕರಿ ಮತ್ತು ತಿಂಡಿಗಳು', 'emoji' => '🥖', 'sub_ids' => '2,5,28'],
            ['id' => '4', 'name' => 'Personal Care & Health', 'kn' => 'ಆರೋಗ್ಯ ಮತ್ತು ಕಾಳಜಿ', 'emoji' => '💊', 'sub_ids' => '3,11,12']
        ];
    }
}

/**
 * Fallback product catalog when database is unavailable
 */
function getStoreFallbackProducts(string $category = '', string $search = ''): array
{
    $catalog = [
        ['id' => 1, 'name' => 'Floor Cleaner 1L', 'kn_name' => 'ಫ್ಲೋರ್ ಕ್ಲೀನರ್', 'price' => 140.00, 'category_id' => '4', 'category_name' => 'Cleaning Supplies', 'icon' => 'fa-bucket', 'images' => 'images/Floor Cleaner 130.jpg', 'is_featured' => 1],
        ['id' => 2, 'name' => 'Toilet Cleaner 750ml', 'kn_name' => 'ಟಾಯ್ಲೆಟ್ ಕ್ಲೀನರ್', 'price' => 160.00, 'category_id' => '4', 'category_name' => 'Cleaning Supplies', 'icon' => 'fa-toilet', 'images' => 'images/Toilet Cleaner 195.jpg', 'is_featured' => 0],
        ['id' => 3, 'name' => 'Glass Cleaner 500ml', 'kn_name' => 'ಗ್ಲಾಸ್ ಕ್ಲೀನರ್', 'price' => 75.00, 'category_id' => '4', 'category_name' => 'Cleaning Supplies', 'icon' => 'fa-window-maximize', 'images' => 'images/Glass Cleaner 75.jpg', 'is_featured' => 0],
        ['id' => 4, 'name' => 'Surface Disinfectant Cleaner', 'kn_name' => 'ಸರ್ಫೇಸ್ ಕ್ಲೀನರ್', 'price' => 130.00, 'category_id' => '4', 'category_name' => 'Cleaning Supplies', 'icon' => 'fa-spray-can-sparkles', 'images' => 'images/Surface Cleaner 130.jpg', 'is_featured' => 0],
        ['id' => 5, 'name' => 'Disinfectant Liquid 1L', 'kn_name' => 'ಡಿಸೆಂಫೆಕ್ಟೆಂಟ್ ಲಿಕ್ವಿಡ್', 'price' => 170.00, 'category_id' => '4', 'category_name' => 'Cleaning Supplies', 'icon' => 'fa-shield-virus', 'images' => 'images/Disinfectant Liquid 170.jpg', 'is_featured' => 0],
        ['id' => 6, 'name' => 'White Phenyl 1L', 'kn_name' => 'ಫಿನಾಯಿಲ್', 'price' => 150.00, 'category_id' => '4', 'category_name' => 'Cleaning Supplies', 'icon' => 'fa-bucket', 'images' => 'images/Phenyl 210.jpg', 'is_featured' => 0],
        ['id' => 7, 'name' => 'Fresh Bread Loaf', 'kn_name' => 'ತಾಜಾ ಬ್ರೆಡ್', 'price' => 47.00, 'category_id' => '2', 'category_name' => 'Bakery', 'icon' => 'fa-bread-slice', 'images' => 'cake.jpg', 'is_featured' => 0],
        ['id' => 8, 'name' => 'Pure Sunflower Cooking Oil 1L', 'kn_name' => 'ಸೂರ್ಯಕಾಂತಿ ಎಣ್ಣೆ', 'price' => 137.00, 'category_id' => '6', 'category_name' => 'Cooking Oil', 'icon' => 'fa-droplet', 'images' => 'kitechen all product.jpg', 'is_featured' => 0],
        ['id' => 9, 'name' => 'Royal Sona Masoori Rice 5kg', 'kn_name' => 'ಸೋನಾ ಮಸೂರಿ ಅಕ್ಕಿ', 'price' => 312.00, 'category_id' => '10', 'category_name' => 'Grains & Cereals', 'icon' => 'fa-wheat-awn', 'images' => 'kitechen all product.jpg', 'is_featured' => 0],
        ['id' => 10, 'name' => 'Farm Fresh Premium Apples 1kg', 'kn_name' => 'ಸೇಬು ಹಣ್ಣುಗಳು', 'price' => 180.00, 'category_id' => '27', 'category_name' => 'Vegetables & Fruits', 'icon' => 'fa-apple-whole', 'images' => 'Banner.png', 'is_featured' => 0],
        ['id' => 11, 'name' => 'Fresh Dairy Milk 1L', 'kn_name' => 'ತಾಜಾ ಹಾಲು', 'price' => 56.00, 'category_id' => '7', 'category_name' => 'Dairy', 'icon' => 'fa-cow', 'images' => 'kitechen all product.jpg', 'is_featured' => 0],
        ['id' => 12, 'name' => 'Premium Almonds Badam 250g', 'kn_name' => 'ಬಾದಾಮಿ', 'price' => 220.00, 'category_id' => '9', 'category_name' => 'Dry Fruits', 'icon' => 'fa-seedling', 'images' => 'kitechen all product.jpg', 'is_featured' => 0],
        ['id' => 13, 'name' => 'JK Copier A4 Paper (500 Sheets)', 'kn_name' => 'JK ಕಾಪಿ A4 ಪೇಪರ್', 'price' => 298.00, 'category_id' => 'paper-products', 'category_name' => 'B2B Stationery', 'icon' => 'fa-file-lines', 'images' => 'images/JK Copier A4 Paper 500 Sheets 75 GSM 285-350.jpg', 'is_featured' => 1],
        ['id' => 14, 'name' => 'A4 Lamination Pouches (100 pcs)', 'kn_name' => 'A4 ಲ್ಯಾಮಿನೇಷನ್ ಪೌಚ್', 'price' => 183.00, 'category_id' => 'stationery', 'category_name' => 'B2B Lamination', 'icon' => 'fa-layer-group', 'images' => 'images/Laminating Sheet.jpg', 'is_featured' => 1],
        ['id' => 15, 'name' => 'Printer Ink Bottle - Black', 'kn_name' => 'ಪ್ರಿಂಟರ್ ಇಂಕ್ ಬ್ಲಾಕ್', 'price' => 423.00, 'category_id' => 'stationery', 'category_name' => 'B2B Ink', 'icon' => 'fa-fill-drip', 'images' => 'images/Printer Ink black.jpg', 'is_featured' => 1],
        ['id' => 16, 'name' => 'Rubber Bands & Band Paper Pack', 'kn_name' => 'ಬ್ಯಾಂಡ್ ಪೇಪರ್ & ರಬ್ಬರ್ ಬ್ಯಾಂಡ್', 'price' => 48.00, 'category_id' => 'stationery', 'category_name' => 'B2B Packaging', 'icon' => 'fa-box-open', 'images' => 'images/Rubber Bands.jpg', 'is_featured' => 0]
    ];
    if ($category !== '') {
        $catalog = array_values(array_filter($catalog, function ($p) use ($category) {
            return (string)$p['category_id'] === (string)$category;
        }));
    }
    if ($search !== '') {
        $q = mb_strtolower($search);
        $catalog = array_values(array_filter($catalog, function ($p) use ($q) {
            return mb_stripos($p['name'], $q) !== false || mb_stripos($p['kn_name'], $q) !== false;
        }));
    }
    return ksrEnrichStoreProductList($catalog);
}

if (!function_exists('ksrEnrichStoreProductImages')) {
    /**
     * Resolve primary image and multi-image gallery variants for storefront products.
     */
    function ksrEnrichStoreProductImages(array $row): array
    {
        $name   = (string)($row['name'] ?? $row['nameEn'] ?? '');
        $rawImg = trim((string)($row['image'] ?? $row['images'] ?? ''));

        $primary = $rawImg !== '' ? normalizeImagePath($rawImg) : '';
        if ($primary === '' && $name !== '' && function_exists('ksrMapDbFallbackImage')) {
            $primary = ksrMapDbFallbackImage($name, '/images/');
        }

        $gallery = [];
        if (function_exists('ksrGetImageVariants')) {
            $seedInput = ($primary !== '' && strpos($primary, '/images/') === 0) ? $primary : '';
            $gallery = ksrGetImageVariants($seedInput, $name, '/images/', 5);
        }
        if ($primary !== '' && !in_array($primary, $gallery, true)) {
            array_unshift($gallery, $primary);
            $gallery = array_slice($gallery, 0, 5);
        }
        if ($primary === '' && !empty($gallery)) {
            $primary = $gallery[0];
        }

        $row['image']   = $primary;
        $row['images']  = $primary;
        $row['gallery'] = $gallery;
        return $row;
    }
}

if (!function_exists('ksrEnrichStoreProductList')) {
    function ksrEnrichStoreProductList(array $rows): array
    {
        return array_map('ksrEnrichStoreProductImages', $rows);
    }
}

if (!function_exists('ksrRenderIndexMediaHtml')) {
    /**
     * Render product card image or multi-image switcher HTML for index.php.
     */
    function ksrRenderIndexMediaHtml(array $p, string $fallbackIcon = 'fa-box'): string
    {
        $name    = htmlspecialchars((string)($p['name'] ?? 'Product'), ENT_QUOTES, 'UTF-8');
        $icon    = htmlspecialchars((string)($p['icon'] ?: $fallbackIcon), ENT_QUOTES, 'UTF-8');
        $gallery = is_array($p['gallery'] ?? null) ? array_values(array_filter($p['gallery'])) : [];
        $primary = !empty($p['image']) ? (string)$p['image'] : ($gallery[0] ?? '');

        if (count($gallery) > 1) {
            $encoded = htmlspecialchars(json_encode($gallery, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
            $thumbs  = '';
            foreach ($gallery as $idx => $src) {
                $sEsc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
                $act  = $idx === 0 ? ' active' : '';
                $thumbs .= '<img src="' . $sEsc . '" alt="" loading="lazy" class="ksr-gal-thumb' . $act . '" onclick="window.ksrSelectImg(this,' . $idx . ',event)" onerror="this.style.display=\'none\'">';
            }
            $firstEsc = htmlspecialchars($gallery[0], ENT_QUOTES, 'UTF-8');
            return '<div class="ksr-gallery" data-imgs="' . $encoded . '" data-idx="0">'
                . '<div class="ksr-gal-stage">'
                . '<img class="ksr-gallery-main" src="' . $firstEsc . '" alt="' . $name . '" loading="lazy" onerror="this.onerror=null;this.style.opacity=\'0.35\'">'
                . '<button type="button" class="ksr-gal-arrow prev" aria-label="Previous image" onclick="window.ksrStepImg(this,-1,event)">&#8249;</button>'
                . '<button type="button" class="ksr-gal-arrow next" aria-label="Next image" onclick="window.ksrStepImg(this,1,event)">&#8250;</button>'
                . '<span class="ksr-gal-badge">1/' . count($gallery) . '</span>'
                . '</div>'
                . '<div class="ksr-gal-thumbs">' . $thumbs . '</div>'
                . '</div>';
        }

        if ($primary !== '') {
            $pEsc = htmlspecialchars($primary, ENT_QUOTES, 'UTF-8');
            return '<img src="' . $pEsc . '" alt="' . $name . '" loading="lazy" onerror="this.outerHTML=\'<i class=\\\'fas ' . $icon . '\\\'></i>\'" />';
        }

        return '<i class="fas ' . $icon . '"></i>';
    }
}

if (!function_exists('getFallbackProducts')) {
    function getFallbackProducts(string $category = '', string $search = ''): array
    {
        return getStoreFallbackProducts($category, $search);
    }
}

/**
 * Get all categories, ordered by name.
 * @return array
 */
function getCategories(): array
{
    global $conn;
    if ($conn) {
        $sql = "SELECT id, name, kn_name, icon FROM categories ORDER BY name ASC";
        $result = @$conn->query($sql);
        if ($result) {
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            if (!empty($rows)) return $rows;
        }
    }
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->query("SELECT id, name, kn_name, icon, emoji FROM categories ORDER BY sort_order ASC, name ASC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) return $rows;
        } catch (Throwable $e) {
        }
    }
    return getFallbackCategories();
}

/**
 * Get a single category by its ID.
 * @param string $id
 * @return array|null
 */
function getCategoryById(string $id): ?array
{
    global $conn;
    if ($conn) {
        try {
            $stmt = $conn->prepare("SELECT id, name, kn_name, icon FROM categories WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("s", $id);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : null;
                $stmt->close();
                if ($row) return $row;
            }
        } catch (Throwable $e) {
        }
    }
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT id, name, kn_name, icon, emoji FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) return $row;
        } catch (Throwable $e) {
        }
    }
    foreach (getFallbackCategories() as $c) {
        if ((string)$c['id'] === (string)$id) return $c;
    }
    return null;
}

/**
 * Get all main categories (groupings), ordered by name.
 * @return array
 */
function getMainCategories(): array
{
    global $conn;
    if ($conn) {
        $sql = "SELECT id, name, kn, emoji, sub_ids FROM main_categories ORDER BY name ASC";
        $result = @$conn->query($sql);
        if ($result) {
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            if (!empty($rows)) return $rows;
        }
    }
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->query("SELECT id, name, kn, emoji, sub_ids FROM main_categories ORDER BY sort_order ASC, name ASC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) return $rows;
        } catch (Throwable $e) {
        }
    }
    return getFallbackMainCategories();
}

/**
 * Get products, optionally filtered by category and/or search term.
 * @param string $category  Category ID filter (empty = all)
 * @param string $search    Search keyword (empty = no filter)
 * @return array
 */
function getProducts(string $category = '', string $search = ''): array
{
    global $conn;
    if ($conn) {
        $sql = "SELECT p.*, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.status = 1";
        $types = '';
        $params = [];

        if ($category !== '') {
            $sql .= " AND (p.category_id = ? OR p.category = ?)";
            $types .= 'ss';
            $params[] = $category;
            $params[] = $category;
        }

        if ($search !== '') {
            $sql .= " AND (p.name LIKE ? OR p.kn_name LIKE ?)";
            $types .= 'ss';
            $searchWild = '%' . $search . '%';
            $params[] = $searchWild;
            $params[] = $searchWild;
        }

        $sql .= " ORDER BY p.name ASC";

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if ($types !== '') {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result) {
                $rows = [];
                while ($row = $result->fetch_assoc()) {
                    $rows[] = ksrEnrichStoreProductImages($row);
                }
                $stmt->close();
                if (!empty($rows)) return $rows;
            } else {
                $stmt->close();
            }
        }
    }

    // PDO Fallback (SQLite / cloud DB)
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $sql = "SELECT p.*, c.name AS category_name
                    FROM products p
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.status = 1";
            $params = [];
            if ($category !== '') {
                $sql .= " AND (p.category_id = ? OR p.category = ?)";
                $params[] = $category;
                $params[] = $category;
            }
            if ($search !== '') {
                $sql .= " AND (p.name LIKE ? OR p.kn_name LIKE ?)";
                $searchWild = '%' . $search . '%';
                $params[] = $searchWild;
                $params[] = $searchWild;
            }
            $sql .= " ORDER BY p.name ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) return ksrEnrichStoreProductList($rows);
        } catch (Throwable $e) {
        }
    }

    return getStoreFallbackProducts($category, $search);
}

/**
 * Get a single product by its ID.
 * @param int $id
 * @return array|null
 */
function getProductById(int $id): ?array
{
    global $conn;
    if ($conn) {
        $stmt = $conn->prepare(
            "SELECT p.*, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE p.id = ? AND p.status = 1"
        );
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $stmt->close();
            if ($row) return ksrEnrichStoreProductImages($row);
        }
    }
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare(
                "SELECT p.*, c.name AS category_name
                 FROM products p
                 LEFT JOIN categories c ON p.category_id = c.id
                 WHERE p.id = ? AND p.status = 1 LIMIT 1"
            );
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) return ksrEnrichStoreProductImages($row);
        } catch (Throwable $e) {
        }
    }
    try {
        // Do not expose ID-based fallback products when a DB connection is
        // available but that ID is absent or disabled in the real catalog.
        getDBConnection();
        return null;
    } catch (Throwable $e) {
        // Offline catalog fallback is only permitted if DB access is absent.
    }
    foreach (getStoreFallbackProducts() as $p) {
        if ((int)$p['id'] === (int)$id) return $p;
    }
    return null;
}

/**
 * Get the first featured product (is_featured = 1).
 * @return array|null
 */
function getFeaturedProduct(): ?array
{
    global $conn;
    if ($conn) {
        $sql = "SELECT p.*, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.is_featured = 1
                LIMIT 1";
        $result = @$conn->query($sql);
        if ($result) {
            $row = $result->fetch_assoc();
            if ($row) return ksrEnrichStoreProductImages($row);
        }
    }
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $sql = "SELECT p.*, c.name AS category_name
                    FROM products p
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.is_featured = 1
                    LIMIT 1";
            $stmt = $pdo->query($sql);
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            if ($row) return ksrEnrichStoreProductImages($row);
        } catch (Throwable $e) {
        }
    }
    $prods = getStoreFallbackProducts();
    return $prods[0] ?? null;
}

/**
 * Get random product recommendations, excluding a specific product ID.
 * Optimized to avoid random database sorting which causes full table scanning.
 * 
 * @param int $excludeId  Product ID to exclude
 * @param int $limit      Number of recommendations
 * @return array
 */
function getRecommendations(int $excludeId = 0, int $limit = 4): array
{
    global $conn;
    if (!$conn) {
        if (function_exists('getDBConnection')) {
            try {
                $pdo = getDBConnection();
                $sql = "SELECT p.*, c.name AS category_name
                        FROM products p
                        LEFT JOIN categories c ON p.category_id = c.id
                        WHERE p.id != ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$excludeId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    shuffle($rows);
                    return ksrEnrichStoreProductList(array_slice($rows, 0, $limit));
                }
            } catch (Throwable $e) {
            }
        }
        $recs = array_filter(getStoreFallbackProducts(), fn($p) => (int)$p['id'] !== (int)$excludeId);
        return array_slice(array_values($recs), 0, $limit);
    }

    // 1. Fetch available product IDs
    $sql = "SELECT id FROM products";
    if ($excludeId > 0) {
        $sql .= " WHERE id != ?";
    }

    $stmt = $conn->prepare($sql);
    if ($excludeId > 0) {
        $stmt->bind_param("i", $excludeId);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $ids = [];
    while ($row = $result->fetch_assoc()) {
        $ids[] = (int)$row['id'];
    }
    $stmt->close();

    if (empty($ids)) {
        return [];
    }

    // 2. Select a random subset of IDs in PHP (O(1) database complexity)
    if (count($ids) <= $limit) {
        $selectedIds = $ids;
    } else {
        $randomKeys = array_rand($ids, $limit);
        $selectedIds = is_array($randomKeys) ? array_map(fn($key) => $ids[$key], $randomKeys) : [$ids[$randomKeys]];
    }

    // 3. Retrieve detail logs for the selected random IDs
    $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
    $sqlLoad = "SELECT p.*, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.id IN ($placeholders)";

    $stmtLoad = $conn->prepare($sqlLoad);

    // Bind parameters dynamically
    $types = str_repeat('i', count($selectedIds));
    $stmtLoad->bind_param($types, ...$selectedIds);
    $stmtLoad->execute();
    $resultLoad = $stmtLoad->get_result();

    $rows = [];
    while ($row = $resultLoad->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmtLoad->close();

    // Shuffle rows to ensure random display order
    shuffle($rows);
    return ksrEnrichStoreProductList($rows);
}

/**
 * Get a category by its slug.
 * @param string $slug
 * @return array|null
 */
function getCategoryBySlug(string $slug): ?array
{
    global $conn;
    if ($conn) {
        try {
            $stmt = $conn->prepare("SELECT id, name, kn_name, icon FROM categories WHERE id = ? OR slug = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("ss", $slug, $slug);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : null;
                $stmt->close();
                if ($row) return $row;
            }
        } catch (Throwable $e) {
            // fallback below
        }
    }
    if (function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT id, name, kn_name, icon, emoji FROM categories WHERE id = ? OR slug = ? LIMIT 1");
            $stmt->execute([$slug, $slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) return $row;
        } catch (Throwable $e) {
        }
    }
    foreach (getFallbackCategories() as $c) {
        if ((string)$c['id'] === (string)$slug || strtolower(str_replace(' ', '-', $c['name'])) === strtolower($slug)) {
            return $c;
        }
    }
    return null;
}

/**
 * Get products by a category slug (alias of getProducts).
 * @param string $category_id
 * @return array
 */
function getProductsByCategory(string $category_id): array
{
    return getProducts($category_id);
}

if (!function_exists('esc')) {
    /**
     * Escape value for safe HTML output.
     * 
     * @param mixed $value
     * @return string
     */
    function esc($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('getCart')) {
    /**
     * Get cart items from session
     * @return array
     */
    function getCart(): array
    {
        return $_SESSION['cart'] ?? [];
    }
}

if (!function_exists('getCartCount')) {
    /**
     * Get cart count (total quantity)
     * @return int
     */
    function getCartCount(): int
    {
        $cart = getCart();
        return array_sum(array_column($cart, 'qty'));
    }
}

if (!function_exists('getCartTotal')) {
    /**
     * Get cart total price
     * @return float|int
     */
    function getCartTotal()
    {
        $cart = getCart();
        return array_sum(array_map(fn($item) => $item['price'] * $item['qty'], $cart));
    }
}

if (!function_exists('getProductSchemaInfo')) {
    /**
     * Get products schema info with static caching to prevent redundant SHOW COLUMNS queries.
     * @return array
     */
    function getProductSchemaInfo(): array
    {
        static $schemaInfo = null;
        if ($schemaInfo === null) {
            $schemaInfo = [
                'desc_col' => 'p.name',
                'img_col' => '""',
                'has_desc' => false,
                'has_img' => false,
                'cat_slug_col' => 'c.id',
                'has_cat_slug' => false,
                'has_weight' => false
            ];
            try {
                $pdo = getDBConnection();
                $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                if ($driver === 'sqlite') {
                    $cols = $pdo->query("PRAGMA table_info(products)")->fetchAll(PDO::FETCH_COLUMN, 1);
                } else {
                    $stmt = $pdo->query("SHOW COLUMNS FROM products");
                    $cols = $stmt->fetchAll(PDO::FETCH_COLUMN);
                }

                if (in_array('description_en', $cols)) {
                    $schemaInfo['desc_col'] = 'p.description_en';
                    $schemaInfo['has_desc'] = true;
                } elseif (in_array('description', $cols)) {
                    $schemaInfo['desc_col'] = 'p.description';
                    $schemaInfo['has_desc'] = true;
                }

                if (in_array('image_url', $cols)) {
                    $schemaInfo['img_col'] = 'p.image_url';
                    $schemaInfo['has_img'] = true;
                } elseif (in_array('images', $cols)) {
                    $schemaInfo['img_col'] = 'p.images';
                    $schemaInfo['has_img'] = true;
                }

                if (in_array('weight', $cols)) {
                    $schemaInfo['has_weight'] = true;
                }

                if ($driver === 'sqlite') {
                    $catCols = $pdo->query("PRAGMA table_info(categories)")->fetchAll(PDO::FETCH_COLUMN, 1);
                } else {
                    $stmt2 = $pdo->query("SHOW COLUMNS FROM categories");
                    $catCols = $stmt2->fetchAll(PDO::FETCH_COLUMN);
                }
                if (in_array('slug', $catCols)) {
                    $schemaInfo['cat_slug_col'] = 'c.slug';
                    $schemaInfo['has_cat_slug'] = true;
                }
            } catch (Throwable $e) {
                // Keep default fallback values
            }
        }
        return $schemaInfo;
    }
}

if (!function_exists('normalizeImagePath')) {
    function normalizeImagePath(?string $rawPath): string
    {
        if (empty($rawPath)) return '';
        $clean = trim(str_replace('\\', '/', $rawPath));
        if ($clean === '') return '';

        // Handle external URLs or data URIs
        if (preg_match('#^https?://#i', $clean) || str_starts_with($clean, 'data:')) {
            return $clean;
        }

        // Static files stored directly at the project root
        $rootAssets = [
            'cake.jpg',
            'banner.png',
            'kitechen all product.jpg',
            'company_logo.jpg',
            'ksr guru ji.jpg'
        ];
        $base = basename($clean);
        if ($base === '' || $base === '.' || $base === '..') return '';

        if (in_array(strtolower($base), $rootAssets, true)) {
            return '/' . $base;
        }

        // All product images in this project are located directly in /images/<filename>
        // Strip any fictitious category subdirectories (e.g. images/oil/, images/Milk/, etc.)
        return '/images/' . $base;
    }
}

register_shutdown_function(function () {
    // Avoid injecting HTML into JSON/AJAX API requests
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    if ($isAjax || isset($_GET['ajax'])) return;

    // Skip API endpoints, payment callbacks, webhooks, checkout actions, cron, and AJAX routes
    if (!empty($_POST['action'])) return;
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (preg_match('#(?:/api/|payment\.php|webhook|razorpay|ajax|cron|status\.php|update_cart\.php|add_cart\.php|checkout\.php)#i', $uri)) return;

    $isJson = false;
    foreach (headers_list() as $h) {
        if (stripos($h, 'Content-Type: application/json') !== false) {
            $isJson = true;
            break;
        }
    }
    if ($isJson) return;
?>
    <!-- Styled Cart Add Toast Popup -->
    <style>
        #ksr-cart-alert-toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(15, 123, 58, 0.15), 0 5px 15px rgba(0, 0, 0, 0.05);
            border: 1px solid #e8f5e9;
            padding: 20px;
            width: 350px;
            z-index: 100000;
            display: none;
            font-family: 'Inter', -apple-system, sans-serif;
            box-sizing: border-box;
            animation: ksrFadeInUp 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        @keyframes ksrFadeInUp {
            from {
                transform: translateY(50px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .ksr-toast-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            border-bottom: 1px solid #f0f7f2;
            padding-bottom: 8px;
        }

        .ksr-toast-title {
            color: #0f7b3a;
            font-weight: 700;
            font-size: 1.05rem;
            display: flex;
            align-items: center;
            gap: 8px;
            font-family: 'Inter', sans-serif;
        }

        .ksr-toast-close {
            background: none;
            border: none;
            font-size: 1.3rem;
            color: #999;
            cursor: pointer;
            padding: 0;
            line-height: 1;
            transition: color 0.2s;
        }

        .ksr-toast-close:hover {
            color: #333;
        }

        .ksr-toast-body {
            font-size: 0.92rem;
            color: #2e3e35;
            margin-bottom: 16px;
            line-height: 1.5;
            font-family: 'Inter', sans-serif;
        }

        .ksr-toast-body strong {
            color: #111;
        }

        .ksr-toast-count {
            display: inline-block;
            margin-top: 6px;
            background: #e8f5e9;
            color: #0f7b3a;
            padding: 3px 10px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .ksr-toast-actions {
            display: flex;
            gap: 12px;
        }

        .ksr-toast-btn {
            flex: 1;
            padding: 10px;
            border-radius: 40px;
            font-size: 0.85rem;
            font-weight: 700;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        .ksr-toast-btn-continue {
            background: #f3f5f4;
            color: #4b6354;
            border: 1px solid #e1e7e4;
        }

        .ksr-toast-btn-continue:hover {
            background: #e8ebe9;
        }

        .ksr-toast-btn-cart {
            background: linear-gradient(135deg, #0f7b3a, #149c4a);
            color: #ffffff;
            border: none;
            box-shadow: 0 4px 10px rgba(15, 123, 58, 0.2);
        }

        .ksr-toast-btn-cart:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(15, 123, 58, 0.3);
        }
    </style>
    <div id="ksr-cart-alert-toast">
        <div class="ksr-toast-header">
            <span class="ksr-toast-title"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="color: #10b981; vertical-align: middle;">
                    <polyline points="20 6 9 17 4 12" />
                </svg> Added to Cart!</span>
            <button class="ksr-toast-close" onclick="closeKsrToast()">&times;</button>
        </div>
        <div class="ksr-toast-body">
            You added <strong id="ksr-toast-item-name">Product</strong><br>
            Quantity: <span id="ksr-toast-item-qty">1</span><br>
            <span class="ksr-toast-count" id="ksr-toast-item-total">Total items in cart: 0</span>
        </div>
        <div class="ksr-toast-actions">
            <button class="ksr-toast-btn ksr-toast-btn-continue" onclick="closeKsrToast()">Continue</button>
            <a href="" id="ksr-toast-item-link" class="ksr-toast-btn ksr-toast-btn-cart">View Cart</a>
        </div>
    </div>
    <script>
        function normalizeImagePathJS(rawPath) {
            if (!rawPath) return '';
            let clean = rawPath.replace(/\\/g, '/');
            const idx = clean.toLowerCase().indexOf('images/');
            if (idx !== -1) {
                clean = clean.substring(idx);
            } else {
                const parts = clean.split('/');
                clean = 'images/' + parts[parts.length - 1];
            }
            clean = clean.replace(/%(?!25)/g, '%25');
            const path = window.location.pathname;
            if (path.includes('/categories/') || path.includes('/cart/') || path.includes('/checkout/') || path.includes('/delivery/') || path.includes('/admin/')) {
                return '../' + clean;
            }
            return clean;
        }

        function closeKsrToast() {
            document.getElementById('ksr-cart-alert-toast').style.display = 'none';
        }

        function showAddedToCartPopup(name, qty, totalItems) {
            document.getElementById('ksr-toast-item-name').innerText = name;
            document.getElementById('ksr-toast-item-qty').innerText = qty;
            document.getElementById('ksr-toast-item-total').innerText = "Total items in cart: " + totalItems;

            var targetLink = document.getElementById('ksr-toast-item-link');
            if (window.location.pathname.indexOf('/categories/') !== -1) {
                targetLink.href = '../cart/cart.php';
            } else if (window.location.pathname.indexOf('/cart/') !== -1 || window.location.pathname.indexOf('/checkout/') !== -1) {
                targetLink.href = 'cart.php';
            } else {
                targetLink.href = 'cart/cart.php';
            }

            var toast = document.getElementById('ksr-cart-alert-toast');
            toast.style.display = 'block';

            if (window._ksrToastTimeout) clearTimeout(window._ksrToastTimeout);
            window._ksrToastTimeout = setTimeout(function() {
                toast.style.display = 'none';
            }, 5000);

            // Dynamically update standard badges
            var selectors = ['#cartCount', '#cartBadge', '.cart-count', '.cart-badge', '#cartCountSpan', '.cart-item-count'];
            selectors.forEach(function(sel) {
                document.querySelectorAll(sel).forEach(function(el) {
                    if (el.tagName === 'INPUT') {
                        el.value = totalItems;
                    } else {
                        el.innerText = totalItems;
                    }
                });
            });
        }
    </script>
<?php
});
