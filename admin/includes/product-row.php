<style>
    .actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 8px 15px;
            text-decoration: none;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            text-align: center;
        }

        .btn-edit {
            background: #28a745;
            color: white;
        }

        .btn-edit:hover {
            background: #218838;
        }

        .btn-delete {
            background: #dc3545;
            color: white;
        }

        .btn-delete:hover {
            background: #c82333;
        }

        .btn-delete-confirm {
            background: #dc3545;
            color: white;
            border: none;
            padding: 5px 10px;
            font-size: 0.85rem;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 8px;
        }

        .empty-state p {
            color: #666;
            margin-bottom: 20px;
        }

        .btn-view {
            background: #0c5a7a;
            color: white;
        }

        .btn-view:hover {
            background: #093f52;
        }
        .drag-column {
            width: 45px;
        }

        .drag-handle {
            cursor: grab;
            text-align: center;
            font-size: 20px;
            color: #777;
            user-select: none;
        }

        .drag-handle:active {
            cursor: grabbing;
        }

        .sortable-product-row.dragging {
            opacity: 0.5;
        }
        .sortable-product-row {
            transition: background .15s ease;
        }

        .sortable-product-row.dragging {
            opacity: .45;
            background: #f7f4ef;
        }

        .sortable-product-row:hover {
            background: #faf8f5;
        }

        .drag-handle {
            cursor: grab;
        }

        .drag-handle:active {
            cursor: grabbing;
        }
</style>

<tr class="sortable-product-row" data-product-id="<?= (int) $product['id']; ?>">
    <td class="drag-handle">
        ☰
    </td>
    <td>
        <img src="<?= get_product_image($product); ?>" class="image-thumb"
                                    alt="<?= htmlspecialchars($product['name']); ?>">   
    </td>
    <td><strong><?= htmlspecialchars($product['name']); ?></strong></td>
    <td><span class="category-badge"><?= htmlspecialchars(get_product_category($product)); ?></span></td>
    <td><?= format_price($product['price']); ?></td>
    <td>
        <?php
            $status = $product['stock_status'];

            switch ($status) {
                case 'instock':
                    $label = 'In Stock';
                    $class = 'in-stock';
                    break;

                case 'outofstock':
                    $label = 'Out of Stock';
                    $class = 'out-of-stock';
                    break;

                default:
                    $label = ucfirst($status);
                    $class = '';
            }
        ?>
        <span class="stock-badge <?= $class; ?>">
            <?= htmlspecialchars($label); ?>
        </span>
    </td>
    <td><?= $product['manage_stock'] ? (int) ($product['stock_quantity'] ?? 0) : '—'; ?></td>
    <td>
        <?php $hidden = is_hidden($product); ?>
        <span class="hidden-badge <?= $hidden ? 'hidden' : 'visible'; ?>">
            <?= $hidden ? 'Hidden' : 'Visible'; ?>
        </span>
    </td>
    <td><?= format_date($product['date_created']); ?></td>
    <td>
        <div class="actions">
            <a href="edit-product.php?id=<?php echo urlencode($product['id']); ?>" class="btn btn-edit">Edit</a>
            
            <a href="delete-product.php?id=<?php echo urlencode($product['id']); ?>" class="btn bbtn-delete"
                onclick="return confirm('Are you sure you want to delete this product?');">
                Delete
            </a>
        </div>
    </td>
</tr>
