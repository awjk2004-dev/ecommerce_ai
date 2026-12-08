<?php

function stripeCartFingerprint(array $cart): string {
    $normalized = [];
    foreach ($cart as $productId => $quantity) {
        $validProductId = filter_var(
            $productId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $validQuantity = filter_var(
            $quantity,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($validProductId === false || $validQuantity === false) {
            throw new InvalidArgumentException('Invalid cart data.');
        }

        $normalized[$validProductId] = $validQuantity;
    }

    ksort($normalized, SORT_NUMERIC);
    return hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
}
