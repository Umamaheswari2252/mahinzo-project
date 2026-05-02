<?php

if (!defined('MHNZ_CART_HANDLING_FEE_ORIGINAL')) {
    define('MHNZ_CART_HANDLING_FEE_ORIGINAL', 10.00);
}

if (!defined('MHNZ_CART_HANDLING_FEE_PAYABLE')) {
    define('MHNZ_CART_HANDLING_FEE_PAYABLE', 0.00);
}

if (!defined('MHNZ_CART_STANDARD_DELIVERY_FEE')) {
    define('MHNZ_CART_STANDARD_DELIVERY_FEE', 30.00);
}

if (!function_exists('mhnz_calculate_cart_totals')) {
    function mhnz_calculate_cart_totals(array $cart): array
    {
        $itemCount = count($cart);
        $subtotal = 0.0;
        $totalMrp = 0.0;

        foreach ($cart as $item) {
            $qty = max(1, (int) ($item['qty'] ?? 0));
            $price = (float) ($item['price'] ?? 0);
            $mrp = max((float) ($item['mrp'] ?? 0), $price);

            $subtotal += $price * $qty;
            $totalMrp += $mrp * $qty;
        }

        $handlingFeeOriginal = $itemCount > 0 ? MHNZ_CART_HANDLING_FEE_ORIGINAL : 0.0;
        $handlingFeePayable = $itemCount > 0 ? MHNZ_CART_HANDLING_FEE_PAYABLE : 0.0;
        $deliveryFee = $itemCount > 0 ? MHNZ_CART_STANDARD_DELIVERY_FEE : 0.0;

        return [
            'item_count' => $itemCount,
            'subtotal' => $subtotal,
            'total_mrp' => $totalMrp,
            'handling_fee_original' => $handlingFeeOriginal,
            'handling_fee_payable' => $handlingFeePayable,
            'delivery_fee' => $deliveryFee,
            'grand_total' => $subtotal + $handlingFeePayable + $deliveryFee,
            'grand_mrp_total' => $totalMrp + $handlingFeeOriginal + $deliveryFee,
        ];
    }
}
