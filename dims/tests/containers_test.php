<?php

require_once __DIR__ . '/../includes/containers.php';

function expectContainers($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

expectContainers(dimsContainerParameters([]) === ['q' => '', 'page' => 1, 'limit' => 50], 'Default pagination changed.');
expectContainers(dimsContainerParameters(['q' => ' India ', 'page' => '2', 'limit' => '100']) === ['q' => 'India', 'page' => 2, 'limit' => 100], 'Search parameters were not normalised.');
foreach ([['q' => []], ['q' => str_repeat('x', 256)], ['page' => '0'], ['page' => '1.5'], ['limit' => '101'], ['limit' => []], ['page' => (string) PHP_INT_MAX]] as $invalid) {
    try {
        dimsContainerParameters($invalid);
        throw new RuntimeException('Invalid parameters were accepted: ' . json_encode($invalid));
    } catch (InvalidArgumentException $expected) {
        // Expected invalid client input.
    }
}
echo "Container parameter tests passed.\n";

if (!in_array('--database', $argv, true)) exit;

require_once __DIR__ . '/../config.php';
if (APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Database tests require a local development database.');
}
$marker = 'Container Test ' . bin2hex(random_bytes(5));
$conn->begin_transaction();
try {
    $insert = $conn->prepare('INSERT INTO shipping_freight (container_number, status, origin_country, origin_port) VALUES (?, ?, ?, ?)');
    foreach (['A' => 'cancelled', 'B' => 'warehouse'] as $suffix => $status) {
        $insert->execute([$marker . $suffix, $status, 'Test Country', 'Test Port']);
    }
    $insert->execute([$marker . 'C%_', 'pending', null, null]);
    $result = dimsGetContainers($conn, dimsContainerParameters(['q' => $marker, 'limit' => '1', 'page' => '2']));
    expectContainers($result['pagination'] === ['page' => 2, 'limit' => 1, 'total' => 3], 'Pagination should count all matches.');
    expectContainers($result['data'][0]['container_number'] === $marker . 'B', 'Container ordering or pagination is incorrect.');
    expectContainers(is_int($result['data'][0]['id']), 'Container IDs should be JSON integers.');
    expectContainers(dimsGetContainers($conn, dimsContainerParameters(['q' => $marker . 'A']))['data'][0]['status'] === 'cancelled', 'Cancelled containers should remain available.');
    expectContainers($result['data'][0]['origin_country'] === 'Test Country', 'Origin country is missing.');
    $literal = dimsGetContainers($conn, dimsContainerParameters(['q' => $marker . 'C%_']));
    expectContainers(count($literal['data']) === 1 && $literal['data'][0]['origin_port'] === null && $literal['data'][0]['eta'] === null, 'Wildcards must be literal and nullable fields preserved.');
    expectContainers(count($literal['data'][0]) === 11, 'The public response field allowlist changed.');
    expectContainers(dimsGetContainers($conn, dimsContainerParameters(['q' => $marker . 'missing']))['data'] === [], 'No matches should return an empty list.');
    $insert->execute(['OriginOnly', 'delivered', $marker . 'Country', $marker . 'Port']);
    expectContainers(count(dimsGetContainers($conn, dimsContainerParameters(['q' => $marker . 'Country']))['data']) === 1, 'Origin country should be searchable.');
    expectContainers(count(dimsGetContainers($conn, dimsContainerParameters(['q' => $marker . 'Port']))['data']) === 1, 'Origin port should be searchable.');
    echo "Container database tests passed.\n";
} finally {
    $conn->rollback();
}
