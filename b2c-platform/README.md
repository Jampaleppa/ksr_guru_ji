# KSR GURU JI B2C Consumer Marketplace (Stage 1)

Standalone PHP 8.2+ / MySQL 8+ B2C consumer marketplace (`b2c-platform/`) with B2B bridge support (`b2b-platform/`).

## Directory Structure

```text
b2c-platform/
├── api/                    # B2C REST API route map (routes.php)
├── app/
│   ├── Controllers/        # CustomerAuth, Catalogue, Cart, Checkout, Order, Wishlist
│   ├── Helpers/            # Database (PDO singleton), Response, Auth, Validator, AuditLog
│   ├── Middleware/         # AuthMiddleware, CsrfMiddleware
│   ├── Models/             # BaseModel, Customer, Shop, Product, Cart, Order, Payment
│   └── Services/           # CartValidationService, CheckoutService, B2bBridgeService
├── config/                 # app.php, database.php
├── database/
│   ├── schema.sql          # 31-table InnoDB utf8mb4 B2C schema
│   └── seeds/
│       └── seed_b2c_initial.sql
├── public/                 # Consumer portal (index.html, product.html, cart.html, account.html)
└── tests/                  # Automated verification & service tests
```

## Setup

1. Create a MySQL 8+ database (default: `ksr_b2c`, `utf8mb4_unicode_ci`).
2. Import `database/schema.sql` and `database/seeds/seed_b2c_initial.sql`.
3. Serve `b2c-platform/public/` as the document root:
   ```bash
   php -S localhost:8001 -t b2c-platform/public b2c-platform/public/index.php
   ```

## PWA Installation & Mobile Testing

- **Manifest & Service Worker**: `public/manifest.json` (icons: `public/assets/icons/icon-192.svg`, `icon-512.svg`), `public/sw.js`, and `public/offline.html`.
- **Desktop / Android Chrome**: Serve `b2c-platform/public/` over `http://localhost:8001` (or HTTPS in production), open DevTools -> Application -> Manifest / Service Workers, or click the **Install App** button.
- **iOS Safari**: Open in Safari -> Share -> **Add to Home Screen**.
- **Mobile Viewport Check**: Test at `375px` and `768px` widths to verify sticky header, mobile bottom navigation bar (Home, Categories, Cart, Orders, Account), and `44px+` tap targets.
