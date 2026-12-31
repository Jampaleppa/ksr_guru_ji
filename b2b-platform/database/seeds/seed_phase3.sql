-- ============================================================================
-- KSR GURU JI B2B Marketplace - Phase 3 Sample Seed Data
-- Includes: Sample Notifications & Support Tickets
-- ============================================================================

SET NAMES utf8mb4;

INSERT INTO notifications (id, user_id, channel, title, body, reference_type, reference_id, is_read) VALUES
(1, 2, 'in_app', 'New Purchase Order Received', 'PO-20261229-GDG001 from Annapurna Hotel Supplies is ready for processing.', 'business', 1, 0),
(2, 3, 'in_app', 'GST Tax Invoice Issued', 'INV-20261229-GDG001 (INR 26,880.00) has been issued for PO-20261229-GDG001.', 'business', 2, 0),
(3, 1, 'in_app', 'Daily Platform Summary Ready', 'Review pending business verifications and seller settlements in Admin Operations.', 'business', NULL, 1)
ON DUPLICATE KEY UPDATE title = VALUES(title);

INSERT INTO support_tickets (id, ticket_number, user_id, business_id, subject, description, priority, status, assigned_to) VALUES
(1, 'TKT-20261229-GDG001', 3, 2, 'Need Net-30 Credit Limit Enhancement', 'Requesting increase from INR 2,50,000 to INR 5,00,000 for festive catering procurement.', 'medium', 'open', 1),
(2, 'TKT-20261229-GDG002', 2, 1, 'Bulk CSV SKU Import Template Question', 'Confirming unit_id mapping for 25 kg bags and 15 L tins in bulk upload.', 'low', 'resolved', 1)
ON DUPLICATE KEY UPDATE subject = VALUES(subject);
