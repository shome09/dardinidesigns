<?php
require_once __DIR__ . '/../includes/batch_inventory.php';
$product = ['meta_data' => [['key' => '_dardini_batch_managed', 'value' => 'yes'], ['key' => '_dardini_batch_revision', 'value' => '7']]];
if (!dimsWooBatchManaged($product) || dimsWooBatchRevision($product) !== 7) throw new RuntimeException('Batch metadata was not recognised.');
$stock = ['woo_batch_managed' => 1, 'woo_batch_revision' => 8];
if (!dimsWooBatchSnapshotIsStale($stock, $product) || !dimsWooBatchSnapshotIsStale($stock, [])) throw new RuntimeException('Older snapshots and missing ownership must not replace tracked stock.');
$stock['woo_batch_revision'] = 7;
if (dimsWooBatchSnapshotIsStale($stock, $product)) throw new RuntimeException('Current batch snapshots should be accepted.');
if (dimsWooBatchManaged(['meta_data' => [['key' => '_dardini_batch_managed', 'value' => 'no']]])) throw new RuntimeException('Untracked products must retain DIMS ownership.');
echo "DIMS batch metadata and stale-snapshot tests passed.\n";
