<?php

/** Validate the public container-list query parameters. */
function dimsContainerParameters($query) {
    $search = $query['q'] ?? '';
    if (!is_string($search) || mb_strlen($search) > 255) {
        throw new InvalidArgumentException('Search must be text of at most 255 characters.');
    }
    $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $limit = filter_var($query['limit'] ?? 50, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
    if ($page === false || $limit === false || $page > intdiv(PHP_INT_MAX, $limit)) {
        throw new InvalidArgumentException('Use a positive page and a limit between 1 and 100.');
    }
    return ['q' => trim($search), 'page' => $page, 'limit' => $limit];
}

/** Return shipping details only; container costs and documents are private. */
function dimsGetContainers($conn, $parameters) {
    $search = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $parameters['q']) . '%';
    $where = "container_number LIKE ? ESCAPE '!' OR origin_country LIKE ? ESCAPE '!'
              OR origin_port LIKE ? ESCAPE '!' OR country_port_origin LIKE ? ESCAPE '!'";
    $count = $conn->prepare("SELECT COUNT(*) AS total FROM shipping_freight WHERE $where");
    $count->execute([$search, $search, $search, $search]);
    $total = (int) $count->get_result()->fetch_assoc()['total'];
    $count->close();

    $statement = $conn->prepare("
        SELECT id, container_number, container_type, container_code, status,
               origin_country, origin_port, country_port_origin, order_date, ship_date, eta
        FROM shipping_freight WHERE $where
        ORDER BY container_number, id LIMIT ? OFFSET ?
    ");
    $statement->execute([$search, $search, $search, $search, $parameters['limit'], ($parameters['page'] - 1) * $parameters['limit']]);
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
    }
    unset($row);
    return [
        'data' => $rows,
        'pagination' => ['page' => $parameters['page'], 'limit' => $parameters['limit'], 'total' => $total],
    ];
}
