<?php

return [
    'id' => 123, 'number' => 'INV-123', 'date_created' => '2026-07-16T12:00:00',
    'currency' => 'USD', 'status' => 'processing',
    'billing' => ['company' => 'AMG STONE', 'first_name' => 'Renée', 'phone' => '480-865-8092'],
    'line_items' => [
        ['id' => 101, 'name' => 'White Calacatta Quartzite', 'quantity' => 2, 'subtotal' => '100.10', 'total' => '90.10'],
        ['id' => 102, 'name' => '<script>alert(1)</script>', 'quantity' => 1, 'subtotal' => '20.20', 'total' => '20.20'],
    ],
    'discount_total' => '10.00', 'shipping_total' => '5.00', 'total_tax' => '8.03',
    'fee_lines' => [['name' => 'Handling', 'total' => '2.00']],
    'total' => '125.33', 'refunds' => [['total' => '-15.10']],
];
