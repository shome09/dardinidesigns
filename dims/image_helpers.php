<?php

function dimsHandleImageUpload($file) {
    if (empty($file['name'])) {
        return null;
    }

    $max_file_size = 2 * 1024 * 1024;
    if (($file['size'] ?? 0) > $max_file_size) {
        throw new Exception('Image must be less than 2MB');
    }

    $image_info = @getimagesize($file['tmp_name']);
    $extensions = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
    ];
    $image_type = $image_info[2] ?? null;
    if (!isset($extensions[$image_type])) {
        throw new Exception('Only JPG, PNG, and GIF files are allowed');
    }

    $current_date = date('M_Y');
    $assets_dir = __DIR__ . '/assets/' . $current_date;
    if (!is_dir($assets_dir) && !mkdir($assets_dir, 0755, true) && !is_dir($assets_dir)) {
        throw new Exception('Failed to create the image directory');
    }

    $basename = time() . '_' . bin2hex(random_bytes(4));
    $filename = $basename . '.' . $extensions[$image_type];
    $file_path = $assets_dir . '/' . $filename;
    if (!dimsMoveAuditedUpload($file['tmp_name'], $file_path)) {
        throw new Exception('Failed to upload image');
    }

    dimsCreateImageThumbnail($file_path, $assets_dir . '/' . $basename . '-thumb.webp');
    return 'assets/' . $current_date . '/' . $filename;
}

function dimsCreateImageThumbnail($source_path, $thumbnail_path) {
    $contents = @file_get_contents($source_path);
    $source = $contents === false ? false : @imagecreatefromstring($contents);
    if ($source === false) {
        return false;
    }

    $source_width = imagesx($source);
    $source_height = imagesy($source);
    $scale = min(1, 480 / max($source_width, $source_height));
    $width = max(1, (int) round($source_width * $scale));
    $height = max(1, (int) round($source_height * $scale));
    $thumbnail = imagecreatetruecolor($width, $height);
    imagealphablending($thumbnail, false);
    imagesavealpha($thumbnail, true);
    imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $width, $height, $source_width, $source_height);
    $created = imagewebp($thumbnail, $thumbnail_path, 78);
    imagedestroy($thumbnail);
    imagedestroy($source);
    return $created;
}

function dimsInventoryImagePath($image_path) {
    if (empty($image_path)) {
        return $image_path;
    }

    $path_info = pathinfo($image_path);
    $thumbnail_path = ($path_info['dirname'] === '.' ? '' : $path_info['dirname'] . '/')
        . $path_info['filename'] . '-thumb.webp';
    return is_file(__DIR__ . '/' . $thumbnail_path) ? $thumbnail_path : $image_path;
}
