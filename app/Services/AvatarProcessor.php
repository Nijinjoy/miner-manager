<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns an uploaded file into a clean JPEG we generated ourselves.
 *
 * Defence in depth against "shell.php renamed to avatar.jpg":
 *  1. Validation checks the REAL content type (finfo magic bytes), not the client's name/extension.
 *  2. GD must be able to decode it as an image, otherwise it is rejected.
 *  3. We re-encode the pixels into a brand-new JPEG. Anything appended or hidden in
 *     EXIF/comments (classic "GIF89a<?php ..." polyglots) is thrown away.
 *  4. The file name is random and the extension is always ".jpg", chosen by us.
 *     getClientOriginalName() is never used.
 *  5. It is stored on the PRIVATE disk (storage/app/private), outside the web root,
 *     so the web server can never execute it, and it is served by a controller with
 *     a fixed Content-Type and X-Content-Type-Options: nosniff.
 *  6. Nginx config (README) also refuses to run PHP anywhere except public/index.php.
 */
class AvatarProcessor
{
    public const MAX_SIDE = 512;

    public function store(UploadedFile $file): string
    {
        $raw = file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Not a valid image.');
        }

        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            throw new RuntimeException('Not a valid image.');
        }

        // Resize down to MAX_SIDE, keeping aspect ratio. This also forces a full re-encode.
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // flatten PNG transparency
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        $path = 'avatars/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $jpeg); // "local" = storage/app/private

        return $path;
    }
}
