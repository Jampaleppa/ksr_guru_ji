<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Middleware\AuthMiddleware;
use B2C\Models\Delivery;
use B2C\Models\Order;
use RuntimeException;

/**
 * B2C Order Tracking, Seller Fulfillment & Delivery Assignment Controller
 */
final class DeliveryController extends BaseController
{
    private Delivery $deliveryModel;
    private Order $orderModel;

    public function __construct(?Delivery $deliveryModel = null, ?Order $orderModel = null)
    {
        $this->deliveryModel = $deliveryModel ?? new Delivery();
        $this->orderModel = $orderModel ?? new Order();
    }

    public function getOrderTracking(int $orderId): never
    {
        $authUser = AuthMiddleware::handle();
        $order = $this->orderModel->findWithDetails($orderId, (int) $authUser['id']);
        if ($order === null) {
            Response::error('Order not found.', 404, [], 'ORDER_NOT_FOUND');
        }

        $tracking = $this->deliveryModel->getTrackingForOrder($orderId);
        $events = [];
        foreach ($tracking as $row) {
            foreach ($row['events'] ?? [] as $ev) {
                $events[] = $ev;
            }
        }

        Response::success([
            'order' => $order,
            'seller_orders' => $order['seller_orders'] ?? [],
            'assignments' => $tracking,
            'tracking_events' => $events,
        ]);
    }

    public function listSellerOrders(): never
    {
        AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $sellerId = $this->getQueryInt('seller_id');
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        Response::success($this->deliveryModel->listSellerOrders($sellerId, $status, $page, $perPage));
    }

    public function updateSellerOrderStatus(int $sellerOrderId): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'status' => 'required|in:accepted,packed,packing,ready_for_pickup,dispatched,out_for_delivery,delivered,completed,cancelled',
            'notes' => 'nullable|string|max:255',
            'location_label' => 'nullable|string|max:150',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $newStatus = (string) $input['status'];
        if ($newStatus === 'packing') {
            $newStatus = 'packed';
        } elseif ($newStatus === 'dispatched') {
            $newStatus = 'out_for_delivery';
        }

        try {
            $updated = $this->deliveryModel->updateSellerOrderStatus(
                $sellerOrderId,
                $newStatus,
                isset($input['notes']) ? trim((string) $input['notes']) : null,
                isset($input['location_label']) ? trim((string) $input['location_label']) : null
            );

            AuditLog::record((int) $authUser['id'], 'seller_order.status_updated', 'seller_order', $sellerOrderId, null, [
                'status' => $newStatus,
            ]);

            Response::success(['seller_order' => $updated], "Seller order status updated to {$newStatus}.");
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'INVALID_STATUS_TRANSITION');
        }
    }

    public function assignDelivery(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'seller_order_id' => 'required|integer|min:1',
            'partner_name' => 'nullable|string|min:2|max:120',
            'rider_name' => 'nullable|string|min:2|max:120',
            'partner_phone' => 'nullable|phone',
            'rider_phone' => 'nullable|phone',
            'vehicle_type' => 'nullable|string|max:40',
            'location_label' => 'nullable|string|max:150',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $sellerOrderId = (int) $input['seller_order_id'];
        $riderName = trim((string) ($input['partner_name'] ?? $input['rider_name'] ?? ''));
        $riderPhone = trim((string) ($input['partner_phone'] ?? $input['rider_phone'] ?? ''));

        if ($riderName === '' || $riderPhone === '') {
            Response::error('partner_name and partner_phone are required.', 422, [], 'VALIDATION_ERROR');
        }

        $so = $this->deliveryModel->getSellerOrder($sellerOrderId);
        if ($so === null) {
            Response::error('Seller order not found.', 404, [], 'SELLER_ORDER_NOT_FOUND');
        }

        $assignmentId = $this->deliveryModel->assignRider(
            $sellerOrderId,
            $riderName,
            $riderPhone,
            (string) ($input['vehicle_type'] ?? 'two_wheeler'),
            isset($input['location_label']) ? trim((string) $input['location_label']) : 'Gajendragad Hub'
        );

        $assignment = $this->deliveryModel->getAssignmentBySellerOrder($sellerOrderId);

        AuditLog::record((int) $authUser['id'], 'delivery.assigned', 'delivery_assignment', $assignmentId, null, [
            'seller_order_id' => $sellerOrderId,
            'rider_name' => $riderName,
        ]);

        Response::success([
            'assignment_id' => $assignmentId,
            'assignment' => $assignment,
            'tracking_event' => ['status_code' => 'assigned', 'message' => "Rider {$riderName} assigned"],
        ], 'Delivery partner assigned.', 201);
    }
}
