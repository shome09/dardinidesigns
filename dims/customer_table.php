<?php
// If this file is opened directly through AJAX,
// include required files.
if (!isset($conn)) {
    require_once 'config.php';
    require_once 'auth.php';
}

$search = trim($_GET['search'] ?? '');

$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 10;   

// Total records
$count_query = "SELECT COUNT(*) AS total
                FROM customers
                WHERE is_active = TRUE";

$count_params = [];

if (!empty($search)) {

    $count_query .= " AND (
        customer_name LIKE ?
        OR email LIKE ?
        OR phone LIKE ?
    )";

    $term = "%{$search}%";
    $count_params = [$term, $term, $term];
}

$count_stmt = $conn->prepare($count_query);

if (!empty($count_params)) {
    $count_stmt->bind_param("sss", ...$count_params);
}

$count_stmt->execute();

$total = $count_stmt
            ->get_result()
            ->fetch_assoc()['total'];

$total_pages = ceil($total / $per_page);

$offset = ($page - 1) * $per_page;


// Customer Query

$query = "
SELECT

    c.id,
    c.customer_name,
    c.email,
    c.phone,
    c.city,
    c.state_province,
    c.created_at,

    COUNT(s.id) AS purchase_count,

    COALESCE(
        SUM(s.sale_amount),
        0
    ) AS lifetime_value

FROM customers c

LEFT JOIN sales s
ON c.id=s.customer_id

WHERE c.is_active=TRUE
";

if (!empty($search)) {

    $query .= "
    AND (
        c.customer_name LIKE ?
        OR c.email LIKE ?
        OR c.phone LIKE ?
    )";
}

$query .= "
GROUP BY c.id
ORDER BY c.created_at DESC
LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($query);

if (!empty($search)) {

    $term = "%{$search}%";

    $stmt->bind_param(
        "sssii",
        $term,
        $term,
        $term,
        $per_page,
        $offset
    );

} else {

    $stmt->bind_param(
        "ii",
        $per_page,
        $offset
    );

}

$stmt->execute();

$customers_result = $stmt->get_result();

?>

<?php if ($customers_result->num_rows > 0): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>City</th>
                            <th>Purchases</th>
                            <th>Lifetime Value</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($customer = $customers_result->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($customer['customer_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($customer['email'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($customer['phone'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($customer['city'] ?? '-'); ?></td>
                                <td><?php echo $customer['purchase_count']; ?></td>
                                <td>$<?php echo number_format($customer['lifetime_value'], 2); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="view_customer.php?id=<?php echo $customer['id']; ?>" class="btn-small btn-view">View</a>
                                        <a href="edit_customer.php?id=<?php echo $customer['id']; ?>" class="btn-small btn-edit">Edit</a>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this customer? This cannot be undone.');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                            <button type="submit" class="btn-small btn-delete">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>

                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=1&search=<?php echo urlencode($search); ?>">&laquo; First</a>
                            <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>">Next</a>
                            <a href="?page=<?php echo $total_pages; ?>&search=<?php echo urlencode($search); ?>">Last &raquo;</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <h3>No customers found</h3>
                    <p><?php echo !empty($search) ? 'Try adjusting your search criteria.' : 'Add your first customer using the form on the left.'; ?></p>
                </div>
            <?php endif; ?>