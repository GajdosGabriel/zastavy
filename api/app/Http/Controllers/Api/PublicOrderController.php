<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Dashboard\OrderAttachmentController;
use App\Enums\OrderStatus;
use App\Models\Attachment;
use App\Models\Order;
use App\Http\Controllers\Controller;

class PublicOrderController extends Controller
{
    public function show(string $uuid)
    {
        $order = Order::where('uuid', $uuid)
            ->with(['customer', 'orderProducts.product', 'shippingMethod', 'paymentMethod', 'attachments', 'stocks'])
            ->firstOrFail();

        $subtotal = $order->priceSum();
        $shipping = (float) ($order->shipping_price ?? 0);
        $fee      = (float) ($order->payment_fee ?? 0);
        $discount = (float) ($order->discount_amount ?? 0);

        return response()->json([
            'data' => [
                'uuid'          => $order->uuid,
                'serial_number' => $order->serial_number,
                'customer_order_number' => $order->customer_order_number,
                'created_at'    => $order->created_at,
                'note'          => $order->note,
                'customer' => $order->billingSnapshot(),
                'snapshot_source' => $order->snapshot_source ?? 'legacy',
                // Kam sa tovar naozaj posiela. `is_custom` hovorí, či ide o inú
                // adresu než sídlo — podľa toho sa vo výpise ukáže aj fakturačná.
                'delivery' => $order->deliverySnapshot(),
                'can_edit_delivery' => $order->canEditDelivery(),
                'shipping_method' => ($order->shipping_method_name || $order->shippingMethod) ? [
                    'name'  => $order->shipping_method_name ?? $order->shippingMethod?->name,
                    'price' => $shipping,
                ] : null,
                'payment_method' => ($order->payment_method_name || $order->paymentMethod) ? [
                    'name' => $order->payment_method_name ?? $order->paymentMethod?->name,
                    'fee'  => $fee,
                ] : null,
                'order_products' => $order->orderProducts->map(fn($op) => [
                    'name'       => $op->product_details->name ?? '—',
                    'variant'    => $op->variant_name,
                    'unit_value' => $op->product_details->unit_value ?? 'ks',
                    'quantity'   => $op->quantity,
                    'storno'     => (int) ($op->storno ?? 0),
                    'price'      => $op->price,
                    'total'      => (int) ($op->storno ?? 0) > 0 ? round(max(0, (int) $op->quantity - (int) $op->storno) * (float) $op->price, 2) : $op->total,
                ]),
                'attachments' => $order->attachments->map(fn (Attachment $attachment) => [
                    'id'       => $attachment->id,
                    'name'     => $attachment->name,
                    'size'     => $attachment->size,
                    'download' => route('public-orders.attachments.show', [$order->uuid, $attachment->id]),
                ]),
                'subtotal'        => $subtotal,
                'shipping_price'  => $shipping,
                'payment_fee'     => $fee,
                'discount_amount' => $discount,
                'price_adjustment' => $order->price_adjustment,
                'adjustment_amount' => $order->adjustmentAmount(),
                'grand_total' => $order->grandTotal(),
                'vat_breakdown' => $order->vatBreakdown(),
                'status' => OrderStatus::fromOrder($order)->toArray(),
                'payment_instructions' => $order->paymentInstructions(),
            ],
        ]);
    }

    /** Stiahnutie prílohy verejného detailu — autorizuje uuid objednávky. */
    public function downloadAttachment(string $uuid, Attachment $attachment)
    {
        $order = Order::where('uuid', $uuid)->firstOrFail();

        return OrderAttachmentController::download($order, $attachment);
    }
}
