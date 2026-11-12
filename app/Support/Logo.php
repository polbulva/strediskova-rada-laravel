<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Logo střediska nahrané v administraci (public/uploads/logo.*).
 */
class Logo
{
    public const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public static function directory(): string
    {
        return public_path('uploads');
    }

    public static function path(): ?string
    {
        foreach (self::TYPES as $extension) {
            $path = self::directory().'/logo.'.$extension;
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function url(): ?string
    {
        $path = self::path();

        return $path ? asset('uploads/'.basename($path)).'?v='.filemtime($path) : null;
    }

    public static function remove(): void
    {
        foreach (self::TYPES as $extension) {
            @unlink(self::directory().'/logo.'.$extension);
        }
    }

    /** Uloží nahrané logo; vrací chybovou zprávu nebo null. */
    public static function save(?UploadedFile $file): ?string
    {
        if (! $file) {
            return 'Nevybrali jste žádný soubor.';
        }
        if (! $file->isValid()) {
            return 'Soubor se nepodařilo nahrát: '.$file->getErrorMessage();
        }
        if ($file->getSize() > 2 * 1024 * 1024) {
            return 'Logo může mít nejvýše 2 MB.';
        }
        $info = @getimagesize($file->getRealPath());
        $extension = $info ? (self::TYPES[$info['mime']] ?? null) : null;
        if (! $extension) {
            return 'Povolené formáty loga jsou PNG, JPEG, GIF a WebP.';
        }
        $directory = self::directory();
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true)) {
            return 'Složku uploads se nepodařilo vytvořit.';
        }
        if (! is_writable($directory)) {
            return 'Do složky uploads nelze zapisovat.';
        }
        self::remove();
        $file->move($directory, 'logo.'.$extension);

        return null;
    }
}
