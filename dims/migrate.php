<?php
echo "Not Allowed";
// require_once 'config.php';

// // Create category_custom_fields table
// $sql1 = "CREATE TABLE IF NOT EXISTS `category_custom_fields` (
//     `id` INT AUTO_INCREMENT PRIMARY KEY,
//     `category_id` INT NOT NULL COMMENT 'Reference to parent category',
//     `field_name` VARCHAR(255) NOT NULL COMMENT 'Internal field name (for form processing)',
//     `field_label` VARCHAR(255) NOT NULL COMMENT 'Display label for the field',
//     `field_type` ENUM('text', 'textarea', 'number', 'date', 'select', 'radio', 'checkbox') NOT NULL DEFAULT 'text' COMMENT 'Type of input field',
//     `field_options` JSON COMMENT 'Options for select/radio/checkbox types as JSON array',
//     `field_order` INT DEFAULT 0 COMMENT 'Display order of fields',
//     `is_required` BOOLEAN DEFAULT FALSE COMMENT 'Whether field is required',
//     `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Whether field is active',
//     `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
//     `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

//     FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE,
//     INDEX idx_category_id (`category_id`),
//     INDEX idx_field_order (`field_order`),
//     INDEX idx_is_active (`is_active`),
//     UNIQUE KEY unique_category_field_name (`category_id`, `field_name`)
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Custom field definitions per category'";

// // Create product_custom_field_values table
// $sql2 = "CREATE TABLE IF NOT EXISTS `product_custom_field_values` (
//     `id` INT AUTO_INCREMENT PRIMARY KEY,
//     `product_id` INT NOT NULL COMMENT 'Reference to stock record',
//     `category_custom_field_id` INT NOT NULL COMMENT 'Reference to field definition',
//     `field_value` LONGTEXT COMMENT 'Actual value stored for this field',
//     `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
//     `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

//     FOREIGN KEY (`product_id`) REFERENCES `stock`(`id`) ON DELETE CASCADE,
//     FOREIGN KEY (`category_custom_field_id`) REFERENCES `category_custom_fields`(`id`) ON DELETE CASCADE,
//     INDEX idx_product_id (`product_id`),
//     INDEX idx_category_custom_field_id (`category_custom_field_id`),
//     UNIQUE KEY unique_product_field (`product_id`, `category_custom_field_id`)
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Custom field values for products'";

// $errors = [];

// if ($conn->query($sql1)) {
//     echo "✓ Created category_custom_fields table<br>";
// } else {
//     $errors[] = "Error creating category_custom_fields: " . $conn->error;
// }

// if ($conn->query($sql2)) {
//     echo "✓ Created product_custom_field_values table<br>";
// } else {
//     $errors[] = "Error creating product_custom_field_values: " . $conn->error;
// }

// if (!empty($errors)) {
//     echo "<br><strong>Errors:</strong><br>";
//     foreach ($errors as $error) {
//         echo "✗ " . htmlspecialchars($error) . "<br>";
//     }
// } else {
//     echo "<br><strong>Migration completed successfully!</strong><br>";
//     echo "You can now use custom category fields.";
// }
?>
