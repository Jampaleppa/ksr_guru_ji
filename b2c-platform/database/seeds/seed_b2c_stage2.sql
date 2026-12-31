-- ============================================================================
-- KSR GURU JI B2C Consumer Marketplace - Stage 2 Sample Seed Data
-- Includes: Sample Order, Seller Order, Delivery Assignment & Tracking,
--           Loyalty Transactions, Referral, Verified Reviews, Tickets & Notifications
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Sample Completed B2C Order for Customer #1 (Deepa Kulkarni)
INSERT INTO orders (id, order_number, idempotency_key, customer_id, delivery_address_id, subtotal, platform_fee, delivery_fee, discount_amount, tax_amount, final_payable, payment_method, payment_status, status) VALUES
(1, 'ORD-20261230-GDG001', 'seed-b2c-ord-001', 1, 1, 427.00, 8.54, 25.00, 0.00, 21.35, 481.89, 'upi', 'paid', 'delivered')
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO seller_orders (id, order_id, seller_order_number, seller_id, shop_id, seller_subtotal, platform_fee, delivery_fee, discount_amount, tax_amount, final_payable, status) VALUES
(1, 1, 'SUB-20261230-GDG001', 1, 1, 427.00, 8.54, 25.00, 0.00, 21.35, 481.89, 'delivered')
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO order_items (id, order_id, seller_order_id, product_id, variant_id, sku, product_name, qty, unit_price, tax_rate, tax_amount, line_total) VALUES
(1, 1, 1, 1, NULL, 'B2C-RICE-5KG', 'Sona Masoori Steam Rice (5 kg)', 1, 285.00, 5.00, 14.25, 299.25),
(2, 1, 1, 2, NULL, 'B2C-OIL-1L',   'Refined Sunflower Oil (1 L Pouch)', 1, 142.00, 5.00, 7.10, 149.10)
ON DUPLICATE KEY UPDATE line_total = VALUES(line_total);

INSERT INTO payments (id, payment_number, idempotency_key, order_id, customer_id, amount, currency, payment_method, status, paid_at) VALUES
(1, 'B2CPAY-20261230-GDG001', 'seed-b2c-pay-001', 1, 1, 481.89, 'INR', 'upi', 'captured', NOW())
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- 2. Delivery Assignment & Tracking Timeline
INSERT INTO delivery_assignments (id, seller_order_id, rider_name, rider_phone, vehicle_type, status, delivered_at) VALUES
(1, 1, 'Manjunath Patil', '9845778899', 'two_wheeler', 'delivered', NOW())
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO delivery_tracking (id, delivery_assignment_id, status_code, message, location_label) VALUES
(1, 1, 'PLACED',           'Order placed by customer',                 'Gajendragad'),
(2, 1, 'ACCEPTED',         'Accepted by KSR Kirana & Family Mart',     'APMC Ron Road'),
(3, 1, 'PACKING',          'Items packed & quality checked',           'APMC Ron Road'),
(4, 1, 'OUT_FOR_DELIVERY', 'Rider Manjunath Patil is on the way',      'Jayanagar Road'),
(5, 1, 'DELIVERED',        'Delivered to customer at Home',            'Jayanagar Extension')
ON DUPLICATE KEY UPDATE message = VALUES(message);

-- 3. Loyalty Transactions & Referral
INSERT INTO loyalty_transactions (id, loyalty_account_id, entry_type, points, balance_after, reference_type, reference_id, remarks) VALUES
(1, 1, 'bonus', 100, 100, 'signup', 1, 'Welcome bonus points'),
(2, 1, 'earn',  50,  150, 'order',  1, 'Earned on ORD-20261230-GDG001')
ON DUPLICATE KEY UPDATE remarks = VALUES(remarks);

INSERT INTO referrals (id, referrer_customer_id, referral_code, reward_points, status) VALUES
(1, 1, 'KSR0001GDG', 50, 'pending')
ON DUPLICATE KEY UPDATE referral_code = VALUES(referral_code);

-- 4. Verified Product Reviews
INSERT INTO reviews (id, product_id, customer_id, order_id, rating, title, comment, is_approved) VALUES
(1, 1, 1, 1, 5, 'Clean & aromatic Sona Masoori', 'Delivered within 35 minutes in Gajendragad, great grain quality.', 1),
(2, 2, 1, 1, 4, 'Fresh stock & sealed pouch',    'Good price compared to local MRP.', 1)
ON DUPLICATE KEY UPDATE rating = VALUES(rating);

-- 5. Support Ticket & Notifications
INSERT INTO support_tickets (id, ticket_number, customer_id, order_id, subject, description, status) VALUES
(1, 'B2CTKT-20261230-GDG001', 1, 1, 'Invoice copy request', 'Please share GST receipt on WhatsApp for my monthly order.', 'resolved')
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO notifications (id, customer_id, channel, title, body, is_read) VALUES
(1, 1, 'in_app', 'Order Delivered!', 'Your order ORD-20261230-GDG001 has been delivered. You earned 50 loyalty points!', 0),
(2, 1, 'in_app', 'Weekend Offer: GAJENDRAGAD50', 'Use code GAJENDRAGAD50 for Flat ₹50 off on orders ₹499+.', 0)
ON DUPLICATE KEY UPDATE title = VALUES(title);
