# KSR GURU JI Marketplace — Requirements Checklist (REQUIREMENTS.md)

This checklist tracks every numbered requirement (R1–R81) from the standalone marketplace brief, where it will be built, whether it is mandatory, and its implementation status. Rows are ticked off with evidence as each requirement is built and verified.

Cross-cutting (build once, centrally, before features that rely on them)

| ID | Requirement | Where it will be done | Mandatory? | Status |
|---|---|---|---|---|
| — | Database schema (20 tables) with foreign keys linking seller-owned records to seller_id/shop_id | `database/schema.sql` | Yes | Not done |
| — | Authentication & role system (customer, seller, admin, delivery partner) — PHP sessions, password hashing, CSRF protection | `auth/` | Yes | Not done |
| — | Authorization middleware — every query filtered by owner ID; sellers cannot touch other sellers' data | `auth/rbac.php` | Yes | Not done |
| — | Input validation & one consistent error handler | `includes/validation.php`, `includes/errors.php` | Yes | Not done |
| — | Audit logging (central logger, ORM hook) | `includes/audit.php` | Yes | Not done |

R1–R81

| ID | Requirement | Where it will be done | Mandatory? | Status |
|---|---|---|---|---|
| R1 | Customer marketplace — browse, search, compare, purchase | Customer website | Yes | Not done |
| R2 | Seller dashboard — shop registration, products, prices, inventory, orders | Seller dashboard | Yes | Not done |
| R3 | Admin dashboard — seller approval, marketplace control, reports | Admin dashboard | Yes | Not done |
| R4 | Delivery dashboard — assignment, pickup, delivery | Delivery dashboard | Yes | Not done |
| R5 | Payment management — UPI, QR, COD, bank transfer, settlements | Payment management | Yes | Not done |
| R6 | B2B wholesale — bulk pricing, quantity enquiries, business orders | B2B section | Yes | Not done |
| R7 | Seller register via mobile number + OTP | Seller registration | Yes | Not done |
| R8 | Seller submits shop and owner details | Seller registration | Yes | Not done |
| R9 | Seller uploads shop logo and images | Seller registration | Yes | Not done |
| R10 | Seller submits business verification documents | Seller registration | Yes | Not done |
| R11 | Seller selects product categories | Seller registration | Yes | Not done |
| R12 | Seller adds shop address and delivery locations | Seller registration | Yes | Not done |
| R13 | Seller adds bank settlement details securely | Seller registration | Yes | Not done |
| R14 | Seller manages multiple shop branches | Shop/branch management | Yes | Not done |
| R15 | Seller views approval status | Seller dashboard | Yes | Not done |
| R16 | Admin approval required before seller becomes verified | Admin verification | Yes | Not done |
| R17 | Seller adds/edits product name | Product management | Yes | Not done |
| R18 | Seller uploads multiple product images | Product management | Yes | Not done |
| R19 | Seller adds/updates product description | Product management | Yes | Not done |
| R20 | Seller selects product category | Product management | Yes | Not done |
| R21 | Seller updates selling price | Product management | Yes | Not done |
| R22 | Seller updates stock quantity | Inventory | Yes | Not done |
| R23 | Product code SKU/barcode | Product management | Yes | Not done |
| R24 | Seller manages offers | Product management | Yes | Not done |
| R25 | Product availability active/inactive | Product management | Yes | Not done |
| R26 | Wholesale price configured | B2B / product | Yes | Not done |
| R27 | Product status — admin approval where required | Product moderation | Yes | Not done |
| R28 | Daily, weekly, monthly product updates supported | Product management | Yes | Not done |
| R29 | Common cart across all categories | Cart | Yes | Not done |
| R30 | Multiple shops in one shopping experience | Cart / checkout | Yes | Not done |
| R31 | Separate seller-wise order fulfilment | Seller orders | Yes | Not done |
| R32 | Product comparison | Customer marketplace | Yes | Not done |
| R33 | Best-selling and trending products | Homepage | Yes | Not done |
| R34 | Wishlist and repeat orders | Customer account | Yes | Not done |
| R35 | Kannada and English search | Customer marketplace | Yes | Not done |
| R36 | Voice search | Customer marketplace | Yes | Not done |
| R37 | Order tracking | Customer account | Yes | Not done |
| R38 | Customer reviews | Reviews | Yes | Not done |
| R39 | Seller product price is seller-defined | Pricing | Yes | Not done |
| R40 | Platform charge ₹5 per product | Pricing / checkout | Yes | Not done |
| R41 | Delivery within Gajendragad ₹15 | Pricing / checkout | Yes | Not done |
| R42 | Delivery outside Gajendragad — location-based | Pricing / checkout | Yes | Not done |
| R43 | Wholesale orders — seller-defined bulk pricing | B2B | Yes | Not done |
| R44 | All charges transparently displayed before checkout | Checkout | Yes | Not done |
| R45 | Reconcile the proposed additional ₹2 with the ₹5 platform-charge model | Pricing config | Yes | Not done |
| R46 | Seller dashboard order states: new, accepted, processing, ready for pickup, dispatched, completed, cancelled, returns/refunds | Seller orders | Yes | Not done |
| R47 | Daily, weekly, monthly sales reports | Seller dashboard | Yes | Not done |
| R48 | Commission and settlement records | Seller dashboard | Yes | Not done |
| R49 | Admin monitors all sellers without exposing one seller's data to another | Admin dashboard | Yes | Not done |
| R50 | Admin: seller registration & verification | Admin | Yes | Not done |
| R51 | Admin: shop and branch management | Admin | Yes | Not done |
| R52 | Admin: product approval and moderation | Admin | Yes | Not done |
| R53 | Admin: categories and subcategories | Admin | Yes | Not done |
| R54 | Admin: customer management | Admin | Yes | Not done |
| R55 | Admin: order management | Admin | Yes | Not done |
| R56 | Admin: payment verification | Admin | Yes | Not done |
| R57 | Admin: COD management | Admin | Yes | Not done |
| R58 | Admin: delivery management | Admin | Yes | Not done |
| R59 | Admin: seller commissions | Admin | Yes | Not done |
| R60 | Admin: seller settlements | Admin | Yes | Not done |
| R61 | Admin: customer reviews | Admin | Yes | Not done |
| R62 | Admin: complaints and suggestions | Admin | Yes | Not done |
| R63 | Admin: offers and promotions | Admin | Yes | Not done |
| R64 | Admin: reports and analytics | Admin | Yes | Not done |
| R65 | Admin: security and audit logs | Admin | Yes | Not done |
| R66 | Database tables: users, sellers, shops, shop_branches, seller_documents, categories, products, product_images, product_variants, inventory, price_history, carts, cart_items, orders, seller_orders, order_items, payments, settlements, delivery_assignments, reviews, notifications, audit_logs | Database | Yes | Not done |
| R67 | Every seller-owned record linked to correct seller/shop ID | Database + queries | Yes | Not done |
| R68 | Sellers cannot access another seller's restricted information | Authorization | Yes | Not done |
| R69 | Stage 1: Foundation — folders, database, login, seller registration, admin permissions | Stage 1 | Yes | Not done |
| R70 | Stage 2: Marketplace — shops, categories, products, images, pricing, inventory | Stage 2 | Yes | Not done |
| R71 | Stage 3: Shopping — search, common cart, checkout, B2B and B2C orders | Stage 3 | Yes | Not done |
| R72 | Stage 4: Payments — UPI, QR, COD, bank transfer, verification, settlements | Stage 4 | Yes | Not done |
| R73 | Stage 5: Operations — delivery, invoices, WhatsApp notifications, customer reviews | Stage 5 | Yes | Not done |
| R74 | Stage 6: Testing and launch — security, performance, mobile compatibility, backups, deployment | Stage 6 | Yes | Not done |
| R75 | Deliverables: complete source code, PHP/MySQL DB scripts, customer marketplace, seller dashboard, super admin dashboard, delivery dashboard, B2B+B2C, API docs, install instructions, testing/deployment docs | Final | Yes | Not done |
| R76 | Existing production website: no modifications | All stages | Yes (mandatory rule) | N/A |
| R77 | Existing production database: no modifications | All stages | Yes (mandatory rule) | N/A |
| R78 | Existing payment configuration: no modifications | All stages | Yes (mandatory rule) | N/A |
| R79 | Existing customer records: no modifications | All stages | Yes (mandatory rule) | N/A |
| R80 | Existing QR codes and merchant settings: no modifications | All stages | Yes (mandatory rule) | N/A |
| R81 | New development: separate project and database | All stages | Yes | N/A |

## Notes

- **R45 (₹2 vs ₹5 reconciliation):** Implement only the ₹5 per-product platform charge as the single source of truth, stored in a `platform_config` table so it can be changed in one place. Document that the ₹2 is superseded and not applied. See `includes/pricing.php`.
- **R41/Gajendragad zone:** Delivery within Gajendragad = flat ₹15; outside = location-based fee. Zone definition (pincode list / radius) to be confirmed. Default: pincode-based.
- **R76–R81:** Protection rules — the new marketplace is a separate folder/database; the existing `ksr_guru_ji_upload` production site, database, payment config, customer records, QR codes and merchant settings are never touched.
- **Stack:** PHP 8+, MySQL, HTML5, CSS3, JavaScript, responsive PWA mobile experience.
