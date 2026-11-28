<?php

namespace App\Modules\Order\Support;

use App\Modules\Order\Models\Order;

class OrderPayload
{
    /**
     * Serialize an order for the POS front-end.
     *
     * @return array<string, mixed>
     */
    public static function make(Order $order): array
    {
        $order->loadMissing(['items.modifiers', 'table.area', 'splitParent', 'mergedInto']);

        return [
            'id' => $order->id,
            'code' => $order->code,
            'type' => $order->type,
            'type_label' => $order->isTakeaway() ? 'Mang về' : 'Tại bàn',
            'source' => $order->source ?? Order::SOURCE_POS,
            'source_label' => $order->source_label,
            'channel' => $order->channel,
            'channel_label' => $order->channel_label,
            'channel_type' => $order->channel_type,
            'channel_type_label' => $order->channel_type_label,
            'is_online' => $order->isOnlineOrder(),
            'is_qr' => $order->isQrOrder(),
            'status' => $order->status,
            'status_label' => $order->status_label,
            'split_from_order_id' => $order->split_from_order_id,
            'split_from_code' => $order->splitParent?->code,
            'merged_into_order_id' => $order->merged_into_order_id,
            'merged_into_code' => $order->mergedInto?->code,
            'table' => $order->table ? [
                'id' => $order->table->id,
                'code' => $order->table->table_code,
                'name' => $order->table->name,
                'area' => $order->table->area?->name,
            ] : null,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_id' => $order->customer_id,
            'note' => $order->note,
            'subtotal' => (float) $order->subtotal,
            'discount_amount' => (float) $order->discount_amount,
            'promotion_discount' => (float) $order->promotion_discount,
            'points_discount' => (float) $order->points_discount,
            'points_redeemed' => (int) $order->points_redeemed,
            'points_earned' => (int) $order->points_earned,
            'promotion' => $order->promotion_id ? [
                'id' => $order->promotion_id,
                'code' => $order->promotion_code,
                'name' => $order->promotion_name,
            ] : null,
            'total' => (float) $order->total,
            'subtotal_text' => vnd($order->subtotal),
            'discount_text' => vnd($order->discount_amount),
            'promotion_discount_text' => vnd($order->promotion_discount),
            'points_discount_text' => vnd($order->points_discount),
            'vat_rate' => (float) $order->vat_rate,
            'vat_amount' => (float) $order->vat_amount,
            'vat_amount_text' => vnd($order->vat_amount),
            'vat_included' => (bool) $order->vat_included,
            'vat_label' => $order->vat_label,
            'total_text' => vnd($order->total),
            'loyalty' => app(\App\Modules\Customer\Support\LoyaltyService::class)->summaryForOrder($order),
            'item_count' => $order->items->count(),
            'quantity_total' => (float) $order->items->sum('quantity'),
            'created_at' => $order->created_at?->toIso8601String(),
            'opened_for' => $order->created_at?->diffForHumans(short: true),
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'unit_price' => (float) $item->unit_price,
                'unit_price_text' => vnd($item->unit_price),
                'quantity' => (float) $item->quantity,
                'line_total' => (float) $item->line_total,
                'line_total_text' => vnd($item->line_total),
                'note' => $item->note,
                'status' => $item->status,
                'status_label' => $item->status_label,
                'is_sent' => $item->isSentToKitchen(),
                'sent_at' => $item->sent_to_kitchen_at?->toIso8601String(),
                'sent_for' => $item->sent_to_kitchen_at?->diffForHumans(short: true),
                'modifiers' => $item->modifiers->map(fn ($modifier) => [
                    'id' => $modifier->id,
                    'modifier_id' => $modifier->modifier_id,
                    'group_name' => $modifier->group_name,
                    'name' => $modifier->name,
                    'price' => (float) $modifier->price,
                    'price_text' => vnd($modifier->price),
                ])->values(),
                'modifiers_text' => $item->modifiers
                    ->map(fn ($modifier) => $modifier->name.((float) $modifier->price > 0 ? ' (+'.vnd($modifier->price).')' : ''))
                    ->implode(', '),
            ])->values(),
        ];
    }
}
