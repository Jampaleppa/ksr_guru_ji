# KSR GURU JI B2B Marketplace Platform

Standalone PHP 8.2+ / MySQL 8+ B2B wholesale & procurement marketplace (`b2b-platform/`).

## Directory Structure

```text
b2b-platform/
├── api/                    # REST API route map (routes.php)
├── app/
│   ├── Controllers/        # Auth, Business, Admin, Supplier, Product, Pricing, Inventory
│   ├── Helpers/            # Database (PDO singleton), Response, Auth, Validator, AuditLog
│   ├── Middleware/         # AuthMiddleware, RoleMiddleware, CsrfMiddleware
│   ├── Models/             # BaseModel, User, BusinessProfile, Category, Product, WholesalePrice, Warehouse, Inventory
│   └── Services/           # PricingService, VerificationService, InventoryService
├── config/                 # app.php, database.php
├── database/
│   ├── schema.sql          # 53-table InnoDB utf8mb4 schema
│   └── seeds/
│       └── seed_initial.sql# 25 B2B categories, 12 units, Gajendragad demo data
├── public/                 # Web root (index.php front controller, portals, assets)
├── storage/                # Private storage (documents/, invoices/, exports/, logs/)
└── tests/                  # Automated verification & service tests
```

## Setup

1. Create a MySQL 8+ database (default: `ksr_b2b`, `utf8mb4_unicode_ci`).
2. Import `database/schema.sql` and `database/seeds/seed_initial.sql`.
3. Configure environment variables if needed (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `APP_KEY`).
4. Serve `b2b-platform/public/` as the document root:
   ```bash
   php -S localhost:8000 -t b2b-platform/public b2b-platform/public/index.php
   ```
5. Open `http://localhost:8000/` for the Wholesale Catalogue, `/business/register` for Business KYC, `/seller/dashboard` for Seller Portal, or `/admin/verifications` for Admin Verification Queue.

## Security Guarantees

- Prepared statements only (`PDO::ATTR_EMULATE_PREPARES => false`).
- Private KYC documents are stored in `storage/documents/` outside `public/`.
- Unverified sellers (`verification_status !== 'approved'`) are blocked from publishing products.
- All verification, pricing, and inventory adjustments are recorded in `audit_logs`.

## PWA Installation & Mobile Testing

- **Manifest & Service Worker**: `public/manifest.json` (icons: `public/assets/icons/icon-192.svg`, `icon-512.svg`), `public/sw.js`, and `public/offline.html`.
- **Desktop / Android Chrome**: Serve `b2b-platform/public/` over `http://localhost:8000` (or HTTPS in production), open DevTools -> Application -> Manifest / Service Workers, or click the **Install App** button in the header.
- **iOS Safari**: Open in Safari -> Share -> **Add to Home Screen** (supported via `apple-mobile-web-app-capable` and in-app iOS install prompt).
- **Mobile Viewport Check**: Test at `375px` and `768px` widths to verify responsive navigation, scrollable tables, and `44px+` tap targets.
