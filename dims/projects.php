<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']); // Admins and managers can manage projects

$user = getCurrentUser();
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;

// Get total count for pagination
$count_query = "SELECT COUNT(*) as total FROM projects WHERE is_active = 1";
$count_result = $conn->query($count_query);
$total = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total / $per_page);

// Get projects with customer info
$offset = ($page - 1) * $per_page;
$sql = "SELECT p.id, p.project_name, p.description, p.status, p.created_at,
               c.customer_name,
               COUNT(s.id) as sales_count,
               COALESCE(SUM(s.sale_amount), 0) as total_value
        FROM projects p
        LEFT JOIN customers c ON p.customer_id = c.id
        LEFT JOIN sales s ON p.id = s.project_id
        WHERE p.is_active = 1
        GROUP BY p.id
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param('ii', $per_page, $offset);
$stmt->execute();
$projects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get customers for dropdown
$customers_result = $conn->query("SELECT id, customer_name FROM customers WHERE is_active = 1 ORDER BY customer_name");
$customers = $customers_result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Projects - Dardini Stock Manager</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f5f5; }

        .container { max-width: 1400px; margin: 20px auto; padding: 0 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .header h1 { font-size: 32px; color: #333; }
        .btn { padding: 12px 24px; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 600; transition: all 0.3s; text-decoration: none; display: inline-block; }
        .btn-primary { background: #d4af37; color: #1a1a1a; }
        .btn-primary:hover { background: #c19b2e; transform: translateY(-2px); box-shadow: 0 4px 8px rgba(212, 175, 55, 0.3); }
        .btn-secondary { background: #757575; color: white; }
        .btn-secondary:hover { background: #616161; }
        .btn-danger { background: #f44336; color: white; }
        .btn-danger:hover { background: #da190b; }
        .btn-small { padding: 6px 12px; font-size: 12px; }

        table { width: 100%; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        th, td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f5f5f5; font-weight: 600; color: #333; }
        tr:hover { background: #fafafa; }

        .badge { padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .badge.active { background: #e8f5e9; color: #2e7d32; }
        .badge.completed { background: #e3f2fd; color: #1565c0; }
        .badge.cancelled { background: #ffebee; color: #c62828; }

        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal.active { display: flex; justify-content: center; align-items: center; }
        .modal-content { background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-header h2 { font-size: 24px; color: #333; }
        .close { font-size: 30px; cursor: pointer; color: #999; }
        .close:hover { color: #333; }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #333; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        .form-group textarea { resize: vertical; min-height: 100px; }

        .alert { padding: 15px; border-radius: 4px; margin-bottom: 20px; }
        .alert.success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .alert.error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }

        .pagination { display: flex; justify-content: center; gap: 10px; margin-top: 30px; padding: 20px; background: #1a1a1a; border-radius: 8px; }
        .pagination a, .pagination span { padding: 10px 16px; background: transparent; color: #d4af37; border: 1px solid #d4af37; border-radius: 4px; text-decoration: none; transition: all 0.3s; }
        .pagination a:hover { background: #d4af37; color: #1a1a1a; }
        .pagination span.active { background: #d4af37; color: #1a1a1a; border-color: #d4af37; }
        .pagination a.disabled { opacity: 0.5; pointer-events: none; }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <div class="header">
            <h1>Projects</h1>
            <button class="btn btn-primary" onclick="openModal()">+ Add Project</button>
        </div>

        <div id="alert" style="display: none;"></div>

        <table>
            <thead>
                <tr>
                    <th>Project Name</th>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Sales</th>
                    <th>Total Value</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($projects as $project): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($project['project_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($project['customer_name'] ?? '-'); ?></td>
                        <td><span class="badge <?php echo $project['status']; ?>"><?php echo ucfirst($project['status']); ?></span></td>
                        <td><?php echo $project['sales_count']; ?></td>
                        <td>$<?php echo number_format($project['total_value'], 2); ?></td>
                        <td><?php echo date('M d, Y', strtotime($project['created_at'])); ?></td>
                        <td>
                            <button class="btn btn-secondary btn-small" onclick="editProject(<?php echo $project['id']; ?>)">Edit</button>
                            <button class="btn btn-danger btn-small" onclick="deleteProject(<?php echo $project['id']; ?>, '<?php echo htmlspecialchars($project['project_name'], ENT_QUOTES); ?>')">Delete</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($projects)): ?>
                    <tr><td colspan="7" style="text-align: center; padding: 40px; color: #999;">No projects found. Click "Add Project" to create one.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=1">First</a>
                    <a href="?page=<?php echo $page - 1; ?>">Previous</a>
                <?php else: ?>
                    <a class="disabled">First</a>
                    <a class="disabled">Previous</a>
                <?php endif; ?>

                <span class="active"><?php echo $page; ?> / <?php echo $total_pages; ?></span>

                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>">Next</a>
                    <a href="?page=<?php echo $total_pages; ?>">Last</a>
                <?php else: ?>
                    <a class="disabled">Next</a>
                    <a class="disabled">Last</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Add/Edit Project Modal -->
    <div id="projectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Add Project</h2>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <form id="projectForm">
                <input type="hidden" id="project_id" name="project_id">
                <div class="form-group">
                    <label>Project Name *</label>
                    <input type="text" name="project_name" id="project_name" required>
                </div>
                <div class="form-group">
                    <label>Customer (Optional)</label>
                    <select name="customer_id" id="customer_id">
                        <option value="">-- None --</option>
                        <?php foreach ($customers as $customer): ?>
                            <option value="<?php echo $customer['id']; ?>"><?php echo htmlspecialchars($customer['customer_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="description"></textarea>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="status">
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const urlParamDir = '.';

        function openModal() {
            document.getElementById('modalTitle').textContent = 'Add Project';
            document.getElementById('projectForm').reset();
            document.getElementById('project_id').value = '';
            document.getElementById('projectModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('projectModal').classList.remove('active');
        }

        async function editProject(id) {
            try {
                const response = await fetch(urlParamDir + `/api/get_project.php?id=${id}`);
                const result = await response.json();

                if (result.success) {
                    document.getElementById('modalTitle').textContent = 'Edit Project';
                    document.getElementById('project_id').value = result.project.id;
                    document.getElementById('project_name').value = result.project.project_name;
                    document.getElementById('customer_id').value = result.project.customer_id || '';
                    document.getElementById('description').value = result.project.description || '';
                    document.getElementById('status').value = result.project.status;
                    document.getElementById('projectModal').classList.add('active');
                } else {
                    showAlert(result.message, 'error');
                }
            } catch (error) {
                showAlert('Error loading project', 'error');
            }
        }

        async function deleteProject(id, name) {
            if (!confirm(`Permanently delete project "${name}"?\n\nThis will remove the project from the database.\nThis action CANNOT be undone.`)) return;

            try {
                const response = await fetch(urlParamDir + '/api/delete_project.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: `project_id=${id}`
                });

                const result = await response.json();
                if (result.success) {
                    showAlert(result.message, 'success');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showAlert(result.message, 'error');
                }
            } catch (error) {
                showAlert('Error deleting project', 'error');
            }
        }

        document.getElementById('projectForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            const projectId = formData.get('project_id');
            const url = projectId ? urlParamDir + '/api/update_project.php' : urlParamDir + '/api/create_project.php';

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                if (result.success) {
                    showAlert(result.message, 'success');
                    closeModal();
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showAlert(result.message, 'error');
                }
            } catch (error) {
                showAlert('Network error', 'error');
            }
        });

        function showAlert(message, type) {
            const alert = document.getElementById('alert');
            alert.textContent = message;
            alert.className = 'alert ' + type;
            alert.style.display = 'block';
            setTimeout(() => alert.style.display = 'none', 5000);
        }
    </script>
</body>
</html>
