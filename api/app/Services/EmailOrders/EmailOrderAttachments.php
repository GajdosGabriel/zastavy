<?php

namespace App\Services\EmailOrders;

use App\Models\Attachment;
use App\Models\EmailOrderDraft;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Výber príloh prijatého e-mailu, ktoré dostane AI spolu s textom. Obsah príloh
 * je rovnako nedôveryhodný vstup ako text mailu.
 *
 * O každej prílohe, ktorá mohla niesť objednávku a AI ju neuvidí, vznikne
 * upozornenie – drobné obrázky z podpisov a elektronické podpisy sa vynechajú ticho.
 */
class EmailOrderAttachments
{
    public const MAX_FILES = 8;

    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    /** Spolu – celý obsah ide v jednej požiadavke ako base64 a drží sa v pamäti workera. */
    public const MAX_TOTAL_BYTES = 15 * 1024 * 1024;

    private const DOCUMENTS = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'rtf' => 'application/rtf',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'txt' => 'text/plain',
    ];

    private const IMAGES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp', IMAGETYPE_GIF => 'image/gif'];

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    /** Elektronický podpis a vizitka – objednávku neobsahujú. */
    private const IGNORED_EXTENSIONS = ['p7s', 'asc', 'vcf'];

    /**
     * @return array{files: array<int, array{name: string, mime: string, data: string}>, unread: array<int, string>}
     *         `data` je base64, `unread` sú upozornenia o neprečítaných prílohách
     */
    public function forAI(EmailOrderDraft $draft): array
    {
        $documents = [];
        $images = [];
        $unread = [];

        foreach ($draft->attachments()->orderBy('id')->get() as $attachment) {
            $name = Str::limit((string) ($attachment->name ?: 'priloha'), 150, '…');
            $extension = strtolower(pathinfo((string) $attachment->name, PATHINFO_EXTENSION));

            if (in_array($extension, self::IGNORED_EXTENSIONS, true)) {
                continue;
            }

            $type = $this->type($attachment, $extension);

            if ($type === null) {
                $unread[] = $this->warning($name, 'nepodporovaný typ');

                continue;
            }

            $disk = Storage::disk($attachment->disk ?: 'local');
            $size = $disk->exists($attachment->path) ? $disk->size($attachment->path) : 0;

            if ($size === 0) {
                $unread[] = $this->warning($name, 'súbor chýba alebo je prázdny');
            } elseif ($size > self::MAX_FILE_BYTES) {
                $unread[] = $this->warning($name, 'väčšia ako '.(self::MAX_FILE_BYTES / 1024 / 1024).' MB');
            } elseif ($type === 'image') {
                $bytes = $disk->get($attachment->path);
                $info = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;

                if (! $info || ! isset(self::IMAGES[$info[2]])) {
                    $unread[] = $this->warning($name, 'poškodený alebo nepodporovaný obrázok');
                } elseif (! $this->decoration($info[0], $info[1], $size)) {
                    $images[] = ['name' => $name, 'mime' => self::IMAGES[$info[2]], 'size' => $size, 'path' => $attachment->path, 'disk' => $disk];
                }
            } else {
                $documents[] = ['name' => $name, 'mime' => $type, 'size' => $size, 'path' => $attachment->path, 'disk' => $disk];
            }
        }

        // Do limitu sa najprv zmestia dokumenty, potom obrázky od najväčšieho (sken pred logom).
        usort($images, fn ($a, $b) => $b['size'] <=> $a['size']);

        $files = [];
        $total = 0;

        foreach ([...$documents, ...$images] as $file) {
            if (count($files) >= self::MAX_FILES) {
                $unread[] = $this->warning($file['name'], 'priveľa príloh');
            } elseif ($total + $file['size'] > self::MAX_TOTAL_BYTES) {
                $unread[] = $this->warning($file['name'], 'prílohy sú spolu príliš veľké');
            } else {
                $bytes = $file['disk']->get($file['path']);
                if (! is_string($bytes) || $bytes === '') {
                    $unread[] = $this->warning($file['name'], 'súbor chýba alebo je prázdny');
                    continue;
                }
                $total += $file['size'];
                $files[] = ['name' => $file['name'], 'mime' => $file['mime'], 'data' => base64_encode($bytes)];
            }
        }

        return ['files' => $files, 'unread' => $unread];
    }

    /** `image`, MIME dokumentu, alebo null = AI ho nevie prečítať. Prípona má prednosť, MIME z mailu býva všeobecné. */
    private function type(Attachment $attachment, string $extension): ?string
    {
        $mime = strtolower((string) $attachment->mime);

        if (isset(self::DOCUMENTS[$extension])) {
            return self::DOCUMENTS[$extension];
        }

        if (in_array($extension, self::IMAGE_EXTENSIONS, true) || in_array($mime, self::IMAGES, true)) {
            return 'image';
        }

        return $mime === 'application/pdf' ? $mime : null;
    }

    /** Logo, ikonka alebo pásik z podpisu. */
    private function decoration(int $width, int $height, int $bytes): bool
    {
        return $bytes < 100 * 1024 && (min($width, $height) < 200 || max($width, $height) < 400);
    }

    private function warning(string $name, string $reason): string
    {
        return 'Prílohu „'.$name.'“ AI nečítala ('.$reason.') – skontrolujte ju ručne.';
    }
}
