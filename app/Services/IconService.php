<?php

namespace App\Services;

use App\Facades\IconStore;
use App\Facades\LogoLib;
use App\Helpers\Helpers;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use Psr\Http\Message\StreamInterface;

class IconService
{
    /**
     * The file extensions supported for icons, without the dot.
     */
    public const array SUPPORTED_FILE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'bmp', 'webp', 'svg'];

    /**
     * Build an icon by fetching the official logo from the preferred icon source,
     * i.e. an online collection or an uploaded icon pack
     */
    public function buildFromOfficialLogo(?string $service) : ?string
    {
        $preferences = Auth::user()
            ? Auth::user()->preferences
            : config('2fauth.preferences');

        $iconPack = Arr::get($preferences, 'iconPack');

        if (Arr::get($preferences, 'iconSource') === 'iconpack' && is_string($iconPack) && $iconPack !== '') {
            try {
                return LogoLib::driver('storage')->getIcon($service, $iconPack);
            } catch (FilesystemException $exception) {
                Log::notice(sprintf('Cannot read icon pack "%s": %s', $iconPack, $exception->getMessage()));

                return null;
            }
        }

        return LogoLib::driver($preferences['iconCollection'])->getIcon($service);
    }

    /**
     * Build an icon from an image resource
     *
     * @param  StreamInterface|File|UploadedFile|string|resource  $resource
     * @param  string  $extension  The file extension, without the dot
     */
    public function buildFromResource($resource, $extension) : ?string
    {
        if (! $resource || ! $extension) {
            return null;
        }

        $filename = Helpers::getRandomFilename($extension);

        if (IconStore::store($filename, $resource)) {
            if (self::isValidImageResource($filename, $resource)) {
                Log::info(sprintf('Image "%s" successfully stored for import', $filename));

                return $filename;
            } else {
                IconStore::delete($filename);
            }
        }

        return null;
    }

    /**
     * Validate a file is a valid image
     *
     * @param  string  $filename
     * @param  string  $content
     */
    public static function isValidImageResource($filename, $content) : bool
    {
        Storage::disk('temp')->put($filename, $content);
        $extension = Str::replace('jpg', 'jpeg', pathinfo($filename, PATHINFO_EXTENSION), false);

        /**
         * @disregard P1013 Undefined method
         */
        $mimeType = Storage::disk('temp')->mimeType($filename);

        $isValid = self::IsSupportedMimeType($mimeType)
            && ($mimeType !== 'image/svg+xml' ? self::IsImage(Storage::disk('temp')->path($filename)) : true)
            && Str::contains($mimeType, $extension, true);

        Storage::disk('temp')->delete($filename);

        return $isValid;
    }

    /**
     * List available icon packs from the configured disk
     *
     * @return Collection<int|string, array{name: string}>
     */
    public static function getIconPacks() : Collection
    {
        $iconPacks = collect();

        foreach (Arr::sort(Storage::disk('iconPacks')->allDirectories()) as $directory) {
            $files = Storage::disk('iconPacks')->files($directory);

            if (str_starts_with($directory, '.') || count($files) === 0) {
                continue;
            }

            foreach ($files as $file) {
                /**
                 * @disregard P1013 Undefined method
                 */
                $mimeType = Storage::disk('iconPacks')->mimeType($file);
                $isImage  = $mimeType !== 'image/svg+xml'
                    ? self::IsImage(Storage::disk('iconPacks')->path($file))
                    : true;

                if ($mimeType && self::IsSupportedMimeType($mimeType) && $isImage) {
                    $iconPacks->push([
                        'name' => $directory,
                    ]);

                    break;
                }
            }
        }

        return $iconPacks;
    }

    /**
     * Check if the given mime type is a supported image type
     */
    private static function IsSupportedMimeType(string $mimeType) : bool
    {
        $acceptedMimeTypes = [
            'image/png',
            'image/jpeg',
            'image/webp',
            'image/bmp',
            'image/x-ms-bmp',
            'image/svg+xml',
        ];

        return in_array(Str::lower($mimeType), $acceptedMimeTypes, true);
    }

    /**
     * Check if the given path is an image file
     */
    private static function IsImage(string $path) : bool
    {
        return getimagesize($path) ? true : false;
    }
}
