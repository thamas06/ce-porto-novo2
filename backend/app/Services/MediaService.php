<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fichiers rangés hors du dossier public. On y accède par un lien signé et
 * temporaire : une photo de membre ne peut pas être ouverte par n'importe qui.
 */
class MediaService
{
    public const AUDIO = ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav', 'mp4'];

    public const DOCUMENTS = ['pdf', 'epub', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'odt'];

    private const MIMES = [
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'mp4' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'opus' => 'audio/ogg', 'wav' => 'audio/wav',
        'pdf' => 'application/pdf', 'epub' => 'application/epub+zip', 'txt' => 'text/plain; charset=UTF-8', 'jpg' => 'image/jpeg',
    ];

    /** Lien valable jusqu'à la fin du lendemain ; stable dans la journée pour que le téléphone réutilise son cache. */
    public static function url(?string $path): ?string
    {
        return $path ? URL::temporarySignedRoute('files', now()->addDay()->endOfDay(), ['path' => $path], absolute: false) : null;
    }

    public static function mime(string $path): string
    {
        return self::MIMES[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    /** @return array{file:string,file_name:string,mime:string,size:int} */
    public function store(UploadedFile $file, string $folder, array $extensions): array
    {
        $extension = Str::lower($file->getClientOriginalExtension());
        $detected = (string) $file->getMimeType();
        $audio = in_array($extension, self::AUDIO, true);
        $suspicious = Str::contains($detected, ['html', 'svg', 'php', 'javascript', 'executable', 'x-dosexec', 'shellscript'])
            || ($audio && ! Str::startsWith($detected, ['audio/', 'video/mp4', 'application/ogg', 'application/octet-stream']))
            || ($extension === 'pdf' && $detected !== 'application/pdf');

        if (! in_array($extension, $extensions, true) || $suspicious) {
            throw ValidationException::withMessages(['file' => 'Ce type de fichier n\'est pas accepté. Formats possibles : '.implode(', ', $extensions).'.']);
        }

        $path = $file->storeAs("media/{$folder}/".now()->format('Y-m'), Str::random(32).'.'.$extension, 'local');

        return ['file' => $path, 'file_name' => mb_substr(basename($file->getClientOriginalName()), 0, 200), 'mime' => self::mime($path), 'size' => $file->getSize()];
    }

    /** Réduit et recompresse l'image. Les données cachées (dont la position GPS) sont perdues au passage. */
    public function image(UploadedFile $file, string $folder, int $max = 1280): string
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true) || $info[0] * $info[1] > 50_000_000) {
            throw ValidationException::withMessages(['image' => 'Image illisible ou trop grande. Utilisez une photo JPG, PNG ou WebP.']);
        }
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $source) {
            throw ValidationException::withMessages(['image' => 'Image illisible.']);
        }

        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file->getRealPath())['Orientation'] ?? 1] ?? 0;
            $source = $angle ? imagerotate($source, $angle, 0) : $source;
        }

        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, $max / max($w, $h));
        [$tw, $th] = [max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale))];
        $target = imagecreatetruecolor($tw, $th);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        imageinterlace($target, true);
        ob_start();
        imagejpeg($target, null, 78);

        $path = "media/{$folder}/".now()->format('Y-m').'/'.Str::random(32).'.jpg';
        Storage::disk('local')->put($path, ob_get_clean());

        return $path;
    }

    public function delete(?string ...$paths): void
    {
        foreach (array_filter($paths) as $path) {
            Storage::disk('local')->delete($path);
        }
    }
}
