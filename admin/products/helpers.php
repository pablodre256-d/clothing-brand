<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

class ProductUploadException extends RuntimeException
{
}

/**
 * Validate size and stock lines entered as "Size, quantity", one per line.
 *
 * @return list<array{size_label: string, stock_quantity: int}>
 */
function parse_product_variants(string $input): array
{
    $variants = [];
    $usedSizes = [];
    $lines = preg_split('/\R/', trim($input)) ?: [];

    foreach ($lines as $lineNumber => $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts = array_map('trim', explode(',', $line));
        if (count($parts) !== 2) {
            throw new InvalidArgumentException('Use one size and stock quantity per line, for example: M, 12.');
        }

        [$sizeLabel, $quantityInput] = $parts;
        $quantity = filter_var(
            $quantityInput,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 1000000]]
        );

        if (
            $sizeLabel === ''
            || strlen($sizeLabel) > 40
            || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9 -]*\z/', $sizeLabel)
            || $quantity === false
        ) {
            throw new InvalidArgumentException(
                'Each size must use letters, numbers, spaces, or hyphens and have a whole-number stock quantity.'
            );
        }

        $sizeKey = strtolower($sizeLabel);
        if (isset($usedSizes[$sizeKey])) {
            throw new InvalidArgumentException('Each size can appear only once.');
        }

        $usedSizes[$sizeKey] = true;
        $variants[] = ['size_label' => $sizeLabel, 'stock_quantity' => $quantity];

        if (count($variants) > 20) {
            throw new InvalidArgumentException('A product can have at most 20 sizes.');
        }
    }

    if ($variants === []) {
        throw new InvalidArgumentException('Add at least one size and stock quantity.');
    }

    return $variants;
}

/**
 * Validate and store a product image using a random server-generated filename.
 */
function upload_product_image(?array $file): ?string
{
    if ($file === null) {
        return null;
    }

    if (
        !isset($file['error'])
    ) {
        throw new ProductUploadException('The image upload data is incomplete.');
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (
        !isset($file['size'], $file['tmp_name'])
        || !is_int($file['error'])
        || !is_int($file['size'])
        || $file['error'] !== UPLOAD_ERR_OK
        || !is_string($file['tmp_name'])
    ) {
        throw new ProductUploadException('The image upload failed. Choose an image under 5 MB and try again.');
    }

    if ($file['size'] < 1 || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new ProductUploadException('Images must be valid uploads no larger than 5 MB.');
    }

    $imageInfo = @getimagesize($file['tmp_name']);
    if (
        !is_array($imageInfo)
        || !isset($imageInfo['mime'], $imageInfo[0], $imageInfo[1])
        || $imageInfo[0] < 1
        || $imageInfo[1] < 1
        || $imageInfo[0] > 10000
        || $imageInfo[1] > 10000
    ) {
        throw new ProductUploadException('The uploaded file is not a valid image or its dimensions are too large.');
    }

    $extensionsByMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $extension = $extensionsByMime[$imageInfo['mime']] ?? null;

    if ($extension === null) {
        throw new ProductUploadException('Use a JPG, PNG, or WebP product image.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $uploadDirectory = __DIR__ . '/../../uploads/products';
    $destination = $uploadDirectory . '/' . $filename;

    if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
        throw new ProductUploadException('The product image folder is missing or not writable.');
    }

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new ProductUploadException('The uploaded image could not be saved.');
    }

    return 'uploads/products/' . $filename;
}

/**
 * Remove only files using the generated product-image naming convention.
 */
function delete_product_image(?string $imagePath): void
{
    if (
        $imagePath === null
        || !preg_match('/\Auploads\/products\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $imagePath)
    ) {
        return;
    }

    $absolutePath = __DIR__ . '/../../' . $imagePath;
    if (is_file($absolutePath) && !unlink($absolutePath)) {
        error_log('Unable to remove product image: ' . $absolutePath);
    }
}

