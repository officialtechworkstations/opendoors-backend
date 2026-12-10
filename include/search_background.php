<?php

const SEARCH_BG_MAX_BYTES = 5242880;
const SEARCH_BG_MIN_WIDTH = 900;
const SEARCH_BG_MIN_HEIGHT = 600;
const SEARCH_BG_RECOMMENDED_WIDTH = 1080;
const SEARCH_BG_RECOMMENDED_HEIGHT = 720;
const SEARCH_BG_MAX_PIXELS = 50000000;
const SEARCH_BG_DIR = 'images/home';
const SEARCH_BG_GENERIC_ERROR = 'Image could not be uploaded. Please try again.';

if (! function_exists('searchBackgroundResult')) {
    function searchBackgroundResult(bool $ok, string $message, int $status, array $extra = []): array
    {
        return array_merge(['ok' => $ok, 'message' => $message, 'status' => $status], $extra);
    }

    function searchBackgroundIniBytes(string $value): int
    {
        $value = trim($value);
        $number = (float) $value;
        $unit = strtolower(substr($value, -1));
        $factor = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824][$unit] ?? 1;
        return (int) ($number * $factor);
    }

    function searchBackgroundServerLimit(): int
    {
        $limits = array_filter([
            searchBackgroundIniBytes((string) ini_get('upload_max_filesize')),
            searchBackgroundIniBytes((string) ini_get('post_max_size')),
        ], static fn ($bytes) => $bytes > 0);
        return $limits ? min($limits) : PHP_INT_MAX;
    }

    function searchBackgroundFormatBytes(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . 'MB' : round($bytes / 1024) . 'KB';
    }

    function searchBackgroundOrient($image, string $path)
    {
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        if ($orientation === 2 || $orientation === 4 || $orientation === 5 || $orientation === 7) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated === false) {
                return false;
            }
            $image = null;
            $image = $rotated;
        }
        return $image;
    }

    function searchBackgroundSave(mysqli $db, array $file, array $crop): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return searchBackgroundResult(false, 'Choose an image to upload.', 422);
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return searchBackgroundResult(false, searchBackgroundServerLimit() < SEARCH_BG_MAX_BYTES
                ? 'The image is larger than this server accepts (' . searchBackgroundFormatBytes(searchBackgroundServerLimit()) . '). Ask the server admin to raise the upload limit to at least 6MB.'
                : 'The image is larger than 5MB. Choose a smaller file.', 422);
        }
        if ($error !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'] ?? '')) {
            return searchBackgroundResult(false, SEARCH_BG_GENERIC_ERROR, 500);
        }

        $tmp = $file['tmp_name'];
        if ((int) filesize($tmp) > SEARCH_BG_MAX_BYTES) {
            return searchBackgroundResult(false, 'The image is larger than 5MB. Choose a smaller file.', 422);
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $loaders = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'];
        if (! isset($loaders[$mime])) {
            return searchBackgroundResult(false, 'Unsupported format. Upload a JPG, PNG or WEBP image.', 422);
        }

        $size = @getimagesize($tmp);
        if (! $size) {
            return searchBackgroundResult(false, 'Unsupported format. Upload a JPG, PNG or WEBP image.', 422);
        }
        if ((int) $size[0] * (int) $size[1] > SEARCH_BG_MAX_PIXELS) {
            return searchBackgroundResult(false, 'The image has too many pixels. Use an image of 50 megapixels or less.', 422);
        }

        ini_set('memory_limit', '512M');
        $image = @$loaders[$mime]($tmp);
        if (! $image) {
            return searchBackgroundResult(false, SEARCH_BG_GENERIC_ERROR, 500);
        }
        if ($mime === 'image/jpeg') {
            $image = searchBackgroundOrient($image, $tmp);
            if (! $image) {
                return searchBackgroundResult(false, SEARCH_BG_GENERIC_ERROR, 500);
            }
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if ($width < SEARCH_BG_MIN_WIDTH || $height < SEARCH_BG_MIN_HEIGHT) {
            $image = null;
            return searchBackgroundResult(false, 'The image is ' . $width . ' × ' . $height . ' pixels. It must be at least ' . SEARCH_BG_MIN_WIDTH . ' × ' . SEARCH_BG_MIN_HEIGHT . ' pixels.', 422);
        }

        $hasCrop = isset($crop['x'], $crop['y'], $crop['width'], $crop['height'])
            && is_numeric($crop['x']) && is_numeric($crop['y']) && is_numeric($crop['width']) && is_numeric($crop['height']);
        if ($hasCrop) {
            $cw = (int) round((float) $crop['width']);
            $ch = (int) round((float) $crop['height']);
            $cx = (int) round((float) $crop['x']);
            $cy = (int) round((float) $crop['y']);
        } else {
            if ($width * SEARCH_BG_RECOMMENDED_HEIGHT <= $height * SEARCH_BG_RECOMMENDED_WIDTH) {
                $cw = $width;
                $ch = (int) round($width * SEARCH_BG_RECOMMENDED_HEIGHT / SEARCH_BG_RECOMMENDED_WIDTH);
            } else {
                $ch = $height;
                $cw = (int) round($height * SEARCH_BG_RECOMMENDED_WIDTH / SEARCH_BG_RECOMMENDED_HEIGHT);
            }
            $cx = (int) floor(($width - $cw) / 2);
            $cy = (int) floor(($height - $ch) / 2);
        }
        $cx = max(0, $cx);
        $cy = max(0, $cy);
        $cw = min($cw, $width - $cx);
        $ch = min($ch, $height - $cy);

        if ($cw <= 0 || $ch <= 0 || abs(($cw / $ch) - (SEARCH_BG_RECOMMENDED_WIDTH / SEARCH_BG_RECOMMENDED_HEIGHT)) > 0.01) {
            $image = null;
            return searchBackgroundResult(false, 'The selected area must keep the 3:2 shape. Reset the crop and try again.', 422);
        }
        if ($cw < SEARCH_BG_MIN_WIDTH || $ch < SEARCH_BG_MIN_HEIGHT) {
            $image = null;
            return searchBackgroundResult(false, 'The selected area is ' . $cw . ' × ' . $ch . ' pixels. Zoom out so it covers at least ' . SEARCH_BG_MIN_WIDTH . ' × ' . SEARCH_BG_MIN_HEIGHT . ' pixels.', 422);
        }

        $outWidth = min($cw, SEARCH_BG_RECOMMENDED_WIDTH);
        $outHeight = (int) round($outWidth * SEARCH_BG_RECOMMENDED_HEIGHT / SEARCH_BG_RECOMMENDED_WIDTH);
        $output = imagecreatetruecolor($outWidth, $outHeight);
        imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
        imagecopyresampled($output, $image, 0, 0, $cx, $cy, $outWidth, $outHeight, $cw, $ch);
        $image = null;

        $root = dirname(__DIR__);
        $dir = $root . '/' . SEARCH_BG_DIR;
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $output = null;
            error_log('searchBackgroundSave: cannot create ' . $dir);
            return searchBackgroundResult(false, SEARCH_BG_GENERIC_ERROR, 500);
        }

        $relative = SEARCH_BG_DIR . '/search-bg-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.jpg';
        $written = imagejpeg($output, $root . '/' . $relative, 85);
        $output = null;
        if (! $written) {
            @unlink($root . '/' . $relative);
            error_log('searchBackgroundSave: cannot write ' . $relative);
            return searchBackgroundResult(false, SEARCH_BG_GENERIC_ERROR, 500);
        }

        $previous = (string) ($db->query('SELECT search_bg_image FROM tbl_setting ORDER BY id LIMIT 1')->fetch_assoc()['search_bg_image'] ?? '');
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare('UPDATE tbl_setting SET search_bg_image = ?, search_bg_updated_at = ? ORDER BY id LIMIT 1');
        $stmt->bind_param('ss', $relative, $now);
        if (! $stmt->execute() || $stmt->affected_rows !== 1) {
            @unlink($root . '/' . $relative);
            error_log('searchBackgroundSave: settings update failed');
            return searchBackgroundResult(false, SEARCH_BG_GENERIC_ERROR, 500);
        }

        if ($previous !== '' && $previous !== $relative && preg_match('#^images/home/search-bg-[0-9]{14}-[0-9a-f]{8}\.jpg$#', $previous)) {
            @unlink($root . '/' . $previous);
        }

        $message = $outWidth < SEARCH_BG_RECOMMENDED_WIDTH
            ? 'Search background published at ' . $outWidth . ' × ' . $outHeight . ' pixels. ' . SEARCH_BG_RECOMMENDED_WIDTH . ' × ' . SEARCH_BG_RECOMMENDED_HEIGHT . ' is recommended for the sharpest result.'
            : 'Search background published.';
        return searchBackgroundResult(true, $message, 200, ['image' => $relative, 'updated_at' => $now, 'width' => $outWidth, 'height' => $outHeight]);
    }
}
