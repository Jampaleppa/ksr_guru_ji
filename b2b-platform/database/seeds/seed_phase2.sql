-- ============================================================================
-- KSR GURU JI B2B Marketplace - Phase 2 Sample Seed Data
-- Includes: Sample RFQ, Quotation, Purchase Order, GST Invoice, Credit Account,
--           Delivery Partner & Seller Settlement
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Sample Credit Account for Buyer Business #2 (Annapurna Hotel Supplies)
INSERT INTO credit_accounts (id, business_id, credit_limit, available_credit, payment_terms_days, status, approved_by) VALUES
(1, 2, 250000.00, 223120.00, 30, 'active', 1)
ON DUPLICATE KEY UPDATE credit_limit = VALUES(credit_limit), available_credit = VALUES(available_credit);

INSERT INTO credit_ledger (id, credit_account_id, entry_type, amount, balance_after, reference_type, reference_id, remarks) VALUES
(1, 1, 'limit_adjustment', 250000.00, 250000.00, 'credit_account', 1, 'Initial B2B Net-30 credit line approved'),
(2, 1, 'debit', 26880.00, 223120.00, 'purchase_order', 1, 'PO-20261229-GDG001 credit utilization')
ON DUPLICATE KEY UPDATE remarks = VALUES(remarks);

-- 2. Sample Delivery Partners (Gajendragad & North Karnataka)
INSERT INTO delivery_partners (id, user_id, business_id, name, partner_type, phone, vehicle_number, service_pincodes, is_active) VALUES
(1, NULL, 1, 'Gadag Local Tempo Fleet (3-Wheeler/Mini)', 'local_transporter', '9845112233', 'KA-26-B-4412', '["582114","582101","582111","582209"]', 1),
(2, NULL, NULL, 'North Karnataka Heavy Freight (Tata Ace / 14ft)', 'third_party_courier', '9845445566', 'KA-25-C-8890', '["582114","580001","583231","587101"]', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- 3. Sample RFQ from Annapurna Hotel Supplies (#2) to KSR Wholesale (#1)
INSERT INTO rfqs (id, rfq_number, buyer_business_id, created_by, title, required_by_date, notes, status) VALUES
(1, 'RFQ-20261229-GDG001', 2, 3, 'Monthly Hotel Kitchen Staples & Oil Requirement', DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Deliver to Station Road, Gajendragad', 'awarded')
ON DUPLICATE KEY UPDATE title = VALUES(title);

INSERT INTO rfq_items (id, rfq_id, product_id, category_id, item_name, specifications, requested_qty, unit_id, target_unit_price) VALUES
(1, 1, 1, 1, 'Sona Masoori Steam Rice (25 kg Bag)', 'Aged 12+ months', 20, 10, 1250.00),
(2, 1, 2, 2, 'Refined Sunflower Oil (15 L Tin)', 'Sealed tin', 5, 2, 2100.00)
ON DUPLICATE KEY UPDATE requested_qty = VALUES(requested_qty);

INSERT INTO rfq_suppliers (id, rfq_id, supplier_business_id, status) VALUES
(1, 1, 1, 'quoted')
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- 4. Sample Quotation from KSR Wholesale (#1)
INSERT INTO quotations (id, quotation_number, rfq_id, seller_business_id, buyer_business_id, subtotal, gst_amount, shipping_amount, total_amount, valid_until, payment_terms, status) VALUES
(1, 'QUO-20261229-GDG001', 1, 1, 2, 35300.00, 1765.00, 0.00, 37065.00, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Net 30 Days', 'accepted')
ON DUPLICATE KEY UPDATE total_amount = VALUES(total_amount);

INSERT INTO quotation_items (id, quotation_id, rfq_item_id, product_id, item_name, qty, unit_price, gst_rate, gst_amount, line_total, lead_time_days) VALUES
(1, 1, 1, 1, 'Sona Masoori Steam Rice (25 kg Bag)', 20, 1240.00, 5.00, 1240.00, 26040.00, 1),
(2, 1, 2, 2, 'Refined Sunflower Oil (15 L Tin)', 5, 2100.00, 5.00, 525.00, 11025.00, 1)
ON DUPLICATE KEY UPDATE line_total = VALUES(line_total);

-- 5. Sample Purchase Order & Intra-State GST Invoice (Karnataka -> Karnataka: CGST 2.5% + SGST 2.5%)
INSERT INTO purchase_orders (id, po_number, buyer_business_id, seller_business_id, quotation_id, created_by, subtotal, gst_amount, shipping_amount, discount_amount, total_amount, payment_mode, status, expected_delivery_date) VALUES
(1, 'PO-20261229-GDG001', 2, 1, 1, 3, 25600.00, 1280.00, 0.00, 0.00, 26880.00, 'credit_net_30', 'accepted', DATE_ADD(CURDATE(), INTERVAL 2 DAY))
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO purchase_order_items (id, purchase_order_id, product_id, variant_id, sku, product_name, hsn_code, qty, unit_price, gst_rate, gst_amount, line_total) VALUES
(1, 1, 1, NULL, 'KSR-RICE-25KG', 'Sona Masoori Steam Rice (25 kg Bag)', '1006', 20, 1280.00, 5.00, 1280.00, 26880.00)
ON DUPLICATE KEY UPDATE line_total = VALUES(line_total);

INSERT INTO invoices (id, invoice_number, purchase_order_id, seller_business_id, buyer_business_id, invoice_date, due_date, subtotal, cgst_amount, sgst_amount, igst_amount, total_amount, status) VALUES
(1, 'INV-20261229-GDG001', 1, 1, 2, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 25600.00, 640.00, 640.00, 0.00, 26880.00, 'issued')
ON DUPLICATE KEY UPDATE total_amount = VALUES(total_amount);

INSERT INTO invoice_items (id, invoice_id, product_id, description, hsn_code, qty, unit_price, gst_rate, tax_amount, line_total) VALUES
(1, 1, 1, 'Sona Masoori Steam Rice (25 kg Bag)', '1006', 20, 1280.00, 5.00, 1280.00, 26880.00)
ON DUPLICATE KEY UPDATE line_total = VALUES(line_total);

INSERT INTO seller_settlements (id, settlement_number, seller_business_id, purchase_order_id, gross_amount, platform_fee, tds_amount, net_payout, status) VALUES
(1, 'STL-20261229-GDG001', 1, 1, 26880.00, 268.80, 25.60, 26585.60, 'pending')
ON DUPLICATE KEY UPDATE net_payout = VALUES(net_payout);
