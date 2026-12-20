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

        .btn-view {
            background: #0c5a7a;
            color: white;
        }

        .btn-view:hover {
            background: #093f52;
        }
</style>

<tr>
    <td>
        <img src="<?= get_product_image($product); ?>" class="image-thumb"
                                    alt="<?= htmlspecialchars($product['name']); ?>">   
    </td>
    <td><strong><?= htmlspecialchars($product['name']); ?></strong></td>
    <td><span class="category-badge"><?= htmlspecialchars(get_product_category($product)); ?></span></td>
    <td><?= format_price($product['price']); ?>
        <?php if (!empty($product['dardini_batches']['tracked'])): ?><br><small>Standard reference price. Select a batch to see its selling price.</small><?php endif; ?>
    </td>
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
    <td>
        <?php $hidden = is_hidden($product); ?>
        <span class="hidden-badge <?= $hidden ? 'hidden' : 'visible'; ?>">
            <?= $hidden ? 'Hidden' : 'Visible'; ?>
        </span>
    </td>
    <td><?= format_date($product['date_created']); ?></td>
    <td>
        <div class="actions">
            <a href="product-details.php?id=<?php echo urlencode($product['id']); ?>" class="btn btn-primary btn-view">
                View More
            </a>
        </div>
    </td>
</tr>
