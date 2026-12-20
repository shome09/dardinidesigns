<?php

/** Canonical positive selling price, in the portals' existing two-decimal format. */
function dardini_batch_price($value) {
    if (!is_string($value) || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
        throw new InvalidArgumentException('Enter a positive batch price with at most two decimal places.');
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    $minor = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    if ($minor <= 0) throw new InvalidArgumentException('The batch selling price must be greater than zero.');
    return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
}

function dardini_batch_quantity($value) {
    $quantity = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($quantity === false) throw new InvalidArgumentException('Quantity must be a positive whole number.');
    return $quantity;
}

function dardini_batch_date($value) {
    if (!is_string($value)) throw new InvalidArgumentException('Enter a valid batch date.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Enter a valid batch date.');
    return $value;
}

function dardini_batch_operation($value) {
    if (!is_string($value) || !preg_match('/^[a-zA-Z0-9:_-]{16,100}$/D', $value)) {
        throw new InvalidArgumentException('A valid operation identifier is required.');
    }
    return $value;
}
