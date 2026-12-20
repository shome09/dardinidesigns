<?php

require_once __DIR__ . '/status-colors.php';

function normalizeFindTeuContainerNumber($container_number) {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$container_number));
}

function isFindTeuContainerNumber($container_number) {
    return preg_match('/^[A-Z]{4}[0-9]{7}$/', normalizeFindTeuContainerNumber($container_number)) === 1;
}

function findTeuNormalizedText($value) {
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function findTeuNodeDirectText($node) {
    $text = '';
    foreach ($node->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE) $text .= ' ' . $child->nodeValue;
    }
    return findTeuNormalizedText($text);
}

function findTeuXPathText($xpath, $expression, $context = null) {
    $nodes = $xpath->query($expression, $context);
    return $nodes && $nodes->length ? findTeuNormalizedText($nodes->item(0)->textContent) : '';
}

function findTeuSplitLocation($location) {
    $parts = preg_split('/\s*,\s*/u', findTeuNormalizedText($location));
    if (!$parts || count($parts) === 1) return ['city' => $parts[0] ?? '', 'country' => ''];
    return ['city' => array_shift($parts), 'country' => implode(', ', $parts)];
}

function findTeuEventStatus($label, $city, $country, $destination_city, $destination_country, $departed) {
    $event = strtolower($label);
    $at_destination = strcasecmp(trim($city), trim($destination_city)) === 0 &&
        ($destination_country === '' || strcasecmp(trim($country), trim($destination_country)) === 0);

    if (preg_match('/delivered|devanned|empty return|returned empty/', $event)) return 'DELIVERED';
    if (strpos($event, 'gate out full') !== false) return 'OUT_FOR_DELIVERY';
    if (strpos($event, 'custom') !== false) return 'CUSTOMS_CLEARANCE';
    if (preg_match('/delay|hold/', $event)) return 'DELAYED';
    if (preg_match('/arrived|discharg/', $event)) return $at_destination ? 'ARRIVED' : 'IN_TRANSIT';
    if (preg_match('/loaded|departed|transship/', $event)) return 'IN_TRANSIT';
    if (strpos($event, 'gate in full') !== false) return 'PORT';
    if (preg_match('/gate out empty|empty release|released empty/', $event)) return 'AT_ORIGIN';
    return $departed ? 'IN_TRANSIT' : 'AT_ORIGIN';
}

function parseFindTeuTrackingHtml($html, $requested_container) {
    if (!class_exists('DOMDocument')) throw new RuntimeException('The PHP DOM extension is required for FindTEU tracking.');
    if (trim((string)$html) === '') throw new RuntimeException('FindTEU returned an empty response.');

    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) throw new RuntimeException('FindTEU returned unreadable tracking data.');

    $xpath = new DOMXPath($document);
    $summary_columns = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' hh2_sd_1 ')]//div[contains(concat(' ', normalize-space(@class), ' '), ' row ')]/div");
    if (!$summary_columns || $summary_columns->length < 4) throw new RuntimeException('FindTEU tracking details were not found.');

    $container_number = normalizeFindTeuContainerNumber(findTeuXPathText($xpath, './/h4[1]', $summary_columns->item(0)));
    if ($container_number !== normalizeFindTeuContainerNumber($requested_container)) {
        throw new RuntimeException('FindTEU returned tracking for a different container.');
    }

    $origin = findTeuSplitLocation(findTeuXPathText($xpath, './/h4[1]', $summary_columns->item(1)));
    $destination = findTeuSplitLocation(findTeuXPathText($xpath, './/h4[1]', $summary_columns->item(2)));
    $origin_date = findTeuXPathText($xpath, './/h6[1]', $summary_columns->item(1));
    $eta_date = findTeuXPathText($xpath, './/h6[1]', $summary_columns->item(2));
    $container_type = preg_replace('/^Container type:\s*/i', '', findTeuXPathText($xpath, './/h6[1]', $summary_columns->item(0)));
    foreach ([$origin_date, $eta_date] as $date) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException('FindTEU returned an invalid route date.');
    }

    $provider_updated_at = null;
    if (preg_match('/Updated at:\s*(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})\s+UTC/i', findTeuNormalizedText($document->textContent), $updated)) {
        $provider_updated_at = $updated[1] . ' ' . $updated[2] . ':00';
    }

    $actual_events = [];
    $expected_events = [];
    $departed = false;
    $event_nodes = $xpath->query("//ul[contains(concat(' ', normalize-space(@class), ' '), ' timeline_map ')]/li[contains(concat(' ', normalize-space(@class), ' '), ' event-list ')]");
    foreach ($event_nodes ?: [] as $event_node) {
        $event_text = findTeuNormalizedText($event_node->textContent);
        if (!preg_match('/(\d{4}-\d{2}-\d{2})/', $event_text, $date_match)) continue;

        $location_node = $xpath->query('.//span[small][1]', $event_node)->item(0);
        $location = $location_node ? findTeuSplitLocation(findTeuNodeDirectText($location_node)) : ['city' => '', 'country' => ''];
        $terminal = $location_node ? findTeuXPathText($xpath, './small[1]', $location_node) : '';
        $label_node = $xpath->query('.//small[not(parent::span)][1]', $event_node)->item(0);
        $label = $label_node ? findTeuNodeDirectText($label_node) : '';
        if ($label === '' && $label_node) $label = findTeuNormalizedText($label_node->textContent);
        $vessel = $label_node ? findTeuXPathText($xpath, './i[1]', $label_node) : '';
        if ($label === '') throw new RuntimeException('FindTEU returned an event without a description.');

        $event = [
            'event_key' => hash('sha256', implode('|', [$date_match[1], $location['city'], $location['country'], $terminal, $label, $vessel])),
            'event_label' => $label,
            'city' => $location['city'],
            'country' => $location['country'],
            'terminal' => $terminal,
            'vessel' => $vessel,
            'event_date' => $date_match[1],
        ];
        if (stripos($document->saveHTML($event_node), 'color:#ccc') !== false) {
            $expected_events[] = $event;
            continue;
        }

        $event['status'] = findTeuEventStatus(
            $label,
            $location['city'],
            $location['country'],
            $destination['city'],
            $destination['country'],
            $departed
        );
        if ($event['status'] === 'IN_TRANSIT') $departed = true;
        $actual_events[] = $event;
    }

    if (empty($actual_events)) throw new RuntimeException('FindTEU returned no completed tracking events.');

    return [
        'container_number' => $container_number,
        'container_type' => trim($container_type),
        'origin' => $origin,
        'origin_date' => $origin_date,
        'destination' => $destination,
        'eta_date' => $eta_date,
        'provider_updated_at' => $provider_updated_at,
        'actual_events' => $actual_events,
        'expected_events' => $expected_events,
    ];
}

function fetchFindTeuTrackingHtml($container_number) {
    $endpoint = getenv('FINDTEU_PUBLIC_TRACK_URL') ?: 'https://www.findteu.com/index.php?route=api/track';
    $url = $endpoint . (strpos($endpoint, '?') === false ? '?' : '&') . http_build_query([
        'nr' => $container_number,
        'scac' => '0',
    ]);
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 75,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; DIMS FindTEU tracking)',
        CURLOPT_HTTPHEADER => [
            'Accept: text/html',
            'Referer: https://www.findteu.com/',
            'X-Requested-With: XMLHttpRequest',
        ],
    ]);
    $html = curl_exec($handle);
    $error = curl_error($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);
    if ($html === false || $error !== '') throw new RuntimeException('FindTEU request failed: ' . $error);
    if ($status !== 200) throw new RuntimeException('FindTEU returned HTTP ' . $status . '.');
    return $html;
}

function markFindTeuSyncFailed($conn, $run_id, $message) {
    $stmt = $conn->prepare("UPDATE freight_tracking_sync_runs SET status = 'failed', error_message = ?, completed_at = NOW() WHERE id = ?");
    $stmt->bind_param('si', $message, $run_id);
    $stmt->execute();
    $stmt->close();
}

function syncFindTeuFreight($conn, $freight_id, $user_id) {
    $stmt = $conn->prepare('SELECT id, container_number FROM shipping_freight WHERE id = ?');
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $freight = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$freight) throw new InvalidArgumentException('Freight not found in DIMS.');

    $container_number = normalizeFindTeuContainerNumber($freight['container_number']);
    if (!isFindTeuContainerNumber($container_number)) throw new InvalidArgumentException('Enter a valid four-letter, seven-digit container number before syncing FindTEU.');

    $stmt = $conn->prepare("SELECT id FROM freight_tracking_sync_runs WHERE freight_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $recent_sync = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($recent_sync) throw new DomainException('Please wait 60 seconds before syncing this container again.');

    $stmt = $conn->prepare("INSERT INTO freight_tracking_sync_runs (freight_id, container_number, status, requested_by) VALUES (?, ?, 'running', ?)");
    $stmt->bind_param('isi', $freight_id, $container_number, $user_id);
    $stmt->execute();
    $run_id = (int)$conn->insert_id;
    $stmt->close();

    try {
        $html = dimsAuditExternal('FindTEU', $container_number, static fn() => fetchFindTeuTrackingHtml($container_number));
        $tracking = parseFindTeuTrackingHtml($html, $container_number);
    } catch (Throwable $error) {
        markFindTeuSyncFailed($conn, $run_id, $error->getMessage());
        throw $error;
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;
        $stmt = $conn->prepare('SELECT id FROM shipping_freight WHERE id = ? FOR UPDATE');
        $stmt->bind_param('i', $freight_id);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) throw new RuntimeException('Freight was removed while FindTEU was loading.');
        $stmt->close();

        $archive_sql = "
            INSERT INTO freight_tracking_update_archive (
                sync_run_id, original_update_id, freight_id, container_number,
                origin_port, origin_country, origin_date, origin_time,
                destination_port, destination_country, status, update_date,
                update_time, on_time, city, state, location_country, timezone,
                eta_date, eta_time, status_notes, carrier_status_notes, source,
                provider_event_key, source_sequence, original_sync_run_id,
                created_by, original_created_at, original_updated_at, archived_by
            )
            SELECT ?, id, freight_id, container_number, origin_port, origin_country,
                   origin_date, origin_time, destination_port, destination_country,
                   status, update_date, update_time, on_time, city, state,
                   location_country, timezone, eta_date, eta_time, status_notes,
                   carrier_status_notes, source, provider_event_key, source_sequence,
                   sync_run_id, created_by, created_at, updated_at, ?
            FROM freight_tracking_updates WHERE freight_id = ?
        ";
        $stmt = $conn->prepare($archive_sql);
        $stmt->bind_param('iii', $run_id, $user_id, $freight_id);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $stmt->close();

        $stmt = $conn->prepare('DELETE FROM freight_tracking_updates WHERE freight_id = ?');
        $stmt->bind_param('i', $freight_id);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM freight_tracking_expected_events WHERE freight_id = ?');
        $stmt->bind_param('i', $freight_id);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $stmt->close();

        $insert = $conn->prepare("
            INSERT INTO freight_tracking_updates (
                freight_id, container_number, origin_port, origin_country,
                origin_date, origin_time, destination_port, destination_country,
                status, update_date, update_time, on_time, city, state,
                location_country, timezone, eta_date, eta_time, status_notes,
                carrier_status_notes, source, provider_event_key, source_sequence,
                sync_run_id, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $origin_time = null;
        $update_time = '00:00:00';
        $on_time = 'Y';
        $state = 'N/A';
        $timezone = 'UTC';
        $eta_time = null;
        $status_notes = '';
        $source = 'findteu';
        foreach ($tracking['actual_events'] as $sequence => $event) {
            $carrier_notes = $event['event_label'];
            if ($event['terminal'] !== '') $carrier_notes .= ' | Terminal: ' . $event['terminal'];
            if ($event['vessel'] !== '') $carrier_notes .= ' | Vessel: ' . $event['vessel'];
            $source_sequence = $sequence + 1;
            $types = 'i' . str_repeat('s', 21) . 'iii';
            $insert->bind_param(
                $types,
                $freight_id,
                $container_number,
                $tracking['origin']['city'],
                $tracking['origin']['country'],
                $tracking['origin_date'],
                $origin_time,
                $tracking['destination']['city'],
                $tracking['destination']['country'],
                $event['status'],
                $event['event_date'],
                $update_time,
                $on_time,
                $event['city'],
                $state,
                $event['country'],
                $timezone,
                $tracking['eta_date'],
                $eta_time,
                $status_notes,
                $carrier_notes,
                $source,
                $event['event_key'],
                $source_sequence,
                $run_id,
                $user_id
            );
            if (!$insert->execute()) throw new RuntimeException($insert->error);
        }
        $insert->close();

        $expected = $conn->prepare("
            INSERT INTO freight_tracking_expected_events
                (freight_id, sync_run_id, event_key, event_label, city, country,
                 terminal, vessel, expected_date, source_sequence)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($tracking['expected_events'] as $sequence => $event) {
            $source_sequence = $sequence + 1;
            $expected->bind_param('iisssssssi', $freight_id, $run_id, $event['event_key'], $event['event_label'], $event['city'], $event['country'], $event['terminal'], $event['vessel'], $event['event_date'], $source_sequence);
            if (!$expected->execute()) throw new RuntimeException($expected->error);
        }
        $expected->close();

        $latest = end($tracking['actual_events']);
        $freight_status = normalizeTrackingStatusForFreight($latest['status']);
        $country_port_origin = implode(', ', array_filter([$tracking['origin']['city'], $tracking['origin']['country']]));
        $stmt = $conn->prepare('UPDATE shipping_freight SET eta = ?, status = ?, origin_port = ?, origin_country = ?, country_port_origin = ?, updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('sssssi', $tracking['eta_date'], $freight_status, $tracking['origin']['city'], $tracking['origin']['country'], $country_port_origin, $freight_id);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $stmt->close();

        $payload = json_encode($tracking, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($payload === false) throw new RuntimeException('Could not encode FindTEU tracking data.');
        $response_hash = hash('sha256', $html);
        $stmt = $conn->prepare("UPDATE freight_tracking_sync_runs SET status = 'success', provider_updated_at = ?, response_hash = ?, parsed_payload = ?, completed_at = NOW() WHERE id = ?");
        $stmt->bind_param('sssi', $tracking['provider_updated_at'], $response_hash, $payload, $run_id);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $stmt->close();
        $conn->commit();
        $transaction_started = false;
        return getFindTeuTrackingDetails($conn, $freight_id);
    } catch (Throwable $error) {
        if ($transaction_started) $conn->rollback();
        markFindTeuSyncFailed($conn, $run_id, $error->getMessage());
        throw $error;
    }
}

function getFindTeuTrackingDetails($conn, $freight_id) {
    $stmt = $conn->prepare("SELECT * FROM freight_tracking_sync_runs WHERE freight_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $last_sync = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($last_sync) unset($last_sync['parsed_payload']);

    $stmt = $conn->prepare("SELECT * FROM freight_tracking_sync_runs WHERE freight_id = ? AND status = 'success' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $sync = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $summary = $sync ? json_decode((string)$sync['parsed_payload'], true) : null;
    if ($sync) unset($sync['parsed_payload']);

    $stmt = $conn->prepare("SELECT * FROM freight_tracking_updates WHERE freight_id = ? AND source = 'findteu' ORDER BY update_date, source_sequence, id");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare('SELECT * FROM freight_tracking_expected_events WHERE freight_id = ? ORDER BY expected_date, source_sequence, id');
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $expected_events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return ['last_sync' => $last_sync, 'sync' => $sync, 'summary' => $summary, 'events' => $events, 'expected_events' => $expected_events];
}

function getFindTeuArchivedTracking($conn, $freight_id) {
    $stmt = $conn->prepare('SELECT * FROM freight_tracking_update_archive WHERE freight_id = ? ORDER BY archived_at DESC, original_created_at DESC, original_update_id DESC');
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $archive = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $archive;
}
