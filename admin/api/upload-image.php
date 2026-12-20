<?php

// require_once dirname(__DIR__) . '/wp_media_config.php';

// header('Content-Type: application/json');


// /*
// |--------------------------------------------------------------------------
// | Only allow POST
// |--------------------------------------------------------------------------
// */

// if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

//     echo json_encode([
//         'success' => false,
//         'message' => 'Only POST requests are allowed.'
//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | Check uploaded file
// |--------------------------------------------------------------------------
// */

// if (
//     !isset($_FILES['file']) ||
//     empty($_FILES['file']['tmp_name'])
// ) {

//     echo json_encode([
//         'success' => false,
//         'message' => 'No file received.'
//     ]);

//     exit;
// }


// $file = $_FILES['file'];


// /*
// |--------------------------------------------------------------------------
// | Check upload error
// |--------------------------------------------------------------------------
// */

// if ($file['error'] !== UPLOAD_ERR_OK) {

//     echo json_encode([
//         'success' => false,
//         'message' => 'Upload error: ' . $file['error']
//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | Validate image
// |--------------------------------------------------------------------------
// */

// $imageInfo = @getimagesize($file['tmp_name']);

// if ($imageInfo === false) {

//     echo json_encode([
//         'success' => false,
//         'message' => 'The uploaded file is not a valid image.'
//     ]);

//     exit;
// }


// $allowedTypes = [
//     'image/jpeg',
//     'image/png',
//     'image/webp',
//     'image/gif'
// ];


// if (!in_array($imageInfo['mime'], $allowedTypes, true)) {

//     echo json_encode([
//         'success' => false,
//         'message' => 'Unsupported image type.'
//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | Read image
// |--------------------------------------------------------------------------
// */

// $imageData = file_get_contents($file['tmp_name']);

// if ($imageData === false) {

//     echo json_encode([
//         'success' => false,
//         'message' => 'Could not read uploaded file.'
//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | WordPress Media API
// |--------------------------------------------------------------------------
// */

// $mediaUrl =
//     'https://staging.dardinidesigns.com/wp-json/wp/v2/media';


// $filename = basename($file['name']);


// $ch = curl_init($mediaUrl);

// curl_setopt_array($ch, [

//     CURLOPT_RETURNTRANSFER => true,

//     CURLOPT_POST => true,

//     CURLOPT_POSTFIELDS => $imageData,

//     CURLOPT_USERPWD =>
//         WP_API_USERNAME . ':' . WP_API_APP_PASSWORD,

//     CURLOPT_HTTPAUTH => CURLAUTH_BASIC,

//     CURLOPT_HTTPHEADER => [

//         'Content-Disposition: attachment; filename="' . $filename . '"',

//         'Content-Type: ' . $imageInfo['mime']

//     ],

//     CURLOPT_TIMEOUT => 120

// ]);


// $response = curl_exec($ch);

// $curlError = curl_error($ch);

// $statusCode = curl_getinfo(
//     $ch,
//     CURLINFO_HTTP_CODE
// );

// curl_close($ch);


// /*
// |--------------------------------------------------------------------------
// | cURL error
// |--------------------------------------------------------------------------
// */

// if ($curlError) {

//     echo json_encode([
//         'success' => false,
//         'message' => 'cURL error: ' . $curlError
//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | Decode WordPress response
// |--------------------------------------------------------------------------
// */

// $data = json_decode($response, true);


// /*
// |--------------------------------------------------------------------------
// | WordPress API error
// |--------------------------------------------------------------------------
// */

// if ($statusCode >= 400 || !is_array($data)) {

//     echo json_encode([

//         'success' => false,

//         'message' => 'WordPress Media API error.',

//         'status' => $statusCode,

//         'response' => $data ?: $response

//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | Verify attachment ID
// |--------------------------------------------------------------------------
// */

// if (empty($data['id'])) {

//     echo json_encode([

//         'success' => false,

//         'message' =>
//             'WordPress did not return a media attachment ID.',

//         'response' => $data

//     ]);

//     exit;
// }


// /*
// |--------------------------------------------------------------------------
// | Success
// |--------------------------------------------------------------------------
// */


// echo json_encode([

//     'success' => true,

//     /*
//      * WordPress Media Library attachment ID
//      */
//     'id' => (int) $data['id'],

//     /*
//      * Keep image_id as well because
//      * image-uploader.js uses this property.
//      */
//     'image_id' => (int) $data['id'],

//     'path' =>
//         $data['source_url'] ?? '',

//     'thumb_path' =>
//         $data['media_details']['sizes']['thumbnail']['source_url']
//         ?? ($data['source_url'] ?? ''),

//     'message' =>
//         'Image uploaded to WordPress Media Library successfully.'

// ]);

// exit;




require_once dirname(__DIR__) . '/wc_admin_config.php';
require_once dirname(__DIR__) . '/wp_media_config.php';

header('Content-Type: application/json');


/*
|--------------------------------------------------------------------------
| Only allow POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    echo json_encode([
        'success' => false,
        'message' => 'Only POST requests are allowed.'
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| Check uploaded file
|--------------------------------------------------------------------------
*/

if (
    !isset($_FILES['file']) ||
    empty($_FILES['file']['tmp_name'])
) {

    echo json_encode([
        'success' => false,
        'message' => 'No file received.'
    ]);

    exit;
}


$file = $_FILES['file'];


/*
|--------------------------------------------------------------------------
| Check upload error
|--------------------------------------------------------------------------
*/

if ($file['error'] !== UPLOAD_ERR_OK) {

    echo json_encode([
        'success' => false,
        'message' => 'Upload error: ' . $file['error']
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| Detect MIME type
|--------------------------------------------------------------------------
*/

$finfo = finfo_open(FILEINFO_MIME_TYPE);

if (!$finfo) {

    echo json_encode([
        'success' => false,
        'message' => 'Could not detect file type.'
    ]);

    exit;
}

$mimeType = finfo_file(
    $finfo,
    $file['tmp_name']
);

finfo_close($finfo);


/*
|--------------------------------------------------------------------------
| Allowed image types
|--------------------------------------------------------------------------
*/

$allowedImageTypes = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif'
];


/*
|--------------------------------------------------------------------------
| Allowed video types
|--------------------------------------------------------------------------
*/

$allowedVideoTypes = [
    'video/mp4',
    'video/quicktime'
];


/*
|--------------------------------------------------------------------------
| Determine media type
|--------------------------------------------------------------------------
*/

$isImage = in_array(
    $mimeType,
    $allowedImageTypes,
    true
);

$isVideo = in_array(
    $mimeType,
    $allowedVideoTypes,
    true
);


/*
|--------------------------------------------------------------------------
| Reject unsupported files
|--------------------------------------------------------------------------
*/

if (!$isImage && !$isVideo) {

    echo json_encode([
        'success' => false,
        'message' => 'Unsupported file type: ' . $mimeType
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| Validate image
|--------------------------------------------------------------------------
*/

if ($isImage) {

    $imageInfo = @getimagesize(
        $file['tmp_name']
    );

    if ($imageInfo === false) {

        echo json_encode([
            'success' => false,
            'message' => 'The uploaded file is not a valid image.'
        ]);

        exit;
    }
}


/*
|--------------------------------------------------------------------------
| Read uploaded file
|--------------------------------------------------------------------------
*/

$fileData = file_get_contents(
    $file['tmp_name']
);

if ($fileData === false) {

    echo json_encode([
        'success' => false,
        'message' => 'Could not read uploaded file.'
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| WordPress Media API
|--------------------------------------------------------------------------
*/

$mediaUrl =
    rtrim(WC_STORE_URL, '/') . '/wp-json/wp/v2/media';


$filename =
    basename($file['name']);


/*
|--------------------------------------------------------------------------
| Upload to WordPress Media Library
|--------------------------------------------------------------------------
*/

$ch = curl_init($mediaUrl);

curl_setopt_array($ch, [

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_POST => true,

    CURLOPT_POSTFIELDS => $fileData,

    CURLOPT_USERPWD =>
        WP_API_USERNAME . ':' . WP_API_APP_PASSWORD,

    CURLOPT_HTTPAUTH => CURLAUTH_BASIC,

    CURLOPT_HTTPHEADER => [

        'Content-Disposition: attachment; filename="' .
        $filename .
        '"',

        'Content-Type: ' . $mimeType

    ],

    CURLOPT_TIMEOUT => 120

]);


$response = curl_exec($ch);

$curlError = curl_error($ch);

$statusCode = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

curl_close($ch);


/*
|--------------------------------------------------------------------------
| cURL error
|--------------------------------------------------------------------------
*/

if ($curlError) {

    echo json_encode([
        'success' => false,
        'message' => 'cURL error: ' . $curlError
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| Decode WordPress response
|--------------------------------------------------------------------------
*/

$data = json_decode(
    $response,
    true
);


/*
|--------------------------------------------------------------------------
| WordPress API error
|--------------------------------------------------------------------------
*/

if (
    $statusCode >= 400 ||
    !is_array($data)
) {

    echo json_encode([

        'success' => false,

        'message' =>
            'WordPress Media API error.',

        'status' =>
            $statusCode,

        'response' =>
            $data ?: $response

    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| Verify attachment ID
|--------------------------------------------------------------------------
*/

if (empty($data['id'])) {

    echo json_encode([

        'success' => false,

        'message' =>
            'WordPress did not return a media attachment ID.',

        'response' =>
            $data

    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| Determine media URL
|--------------------------------------------------------------------------
*/

$sourceUrl =
    $data['source_url'] ?? '';


/*
|--------------------------------------------------------------------------
| Thumbnail
|--------------------------------------------------------------------------
|
| Images may have generated thumbnails.
| Videos normally won't have a thumbnail from this endpoint,
| so use the video URL as fallback.
|--------------------------------------------------------------------------
*/

$thumbPath =
    $sourceUrl;

if (
    $isImage &&
    !empty(
        $data['media_details']['sizes']['thumbnail']['source_url']
    )
) {

    $thumbPath =
        $data['media_details']['sizes']['thumbnail']['source_url'];
}


/*
|--------------------------------------------------------------------------
| Success
|--------------------------------------------------------------------------
*/

echo json_encode([

    'success' => true,

    /*
     * WordPress Media Library attachment ID
     */
    'id' => (int) $data['id'],

    /*
     * Existing image-uploader.js expects image_id too
     */
    'image_id' => (int) $data['id'],

    /*
     * Image or video URL
     */
    'path' => $sourceUrl,

    /*
     * Image thumbnail OR video URL
     */
    'thumb_path' => $thumbPath,

    /*
     * Tell JavaScript what was uploaded
     */
    'media_type' =>
        $isVideo ? 'video' : 'image',

    'mime_type' =>
        $mimeType,

    'message' =>
        $isVideo
            ? 'Video uploaded to WordPress Media Library successfully.'
            : 'Image uploaded to WordPress Media Library successfully.'

]);

exit;