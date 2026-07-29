<?php

namespace App\Support;

use App\Models\Survey;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Archivos adjuntos a una respuesta.
 *
 * Los sube gente anonima, asi que van al disco PRIVADO. Nunca a public/: ahi
 * un .html o un .svg subido se serviria desde nuestro dominio y podria correr
 * scripts con las cookies de quien lo abra.
 *
 * El nombre en disco es aleatorio; el original solo se guarda como dato para
 * mostrarlo. Asi un nombre malicioso no puede escaparse de la carpeta ni
 * pisar otro archivo.
 */
class AnswerFiles
{
    public static function disk(): string
    {
        return config('builder.uploads.disk', 'local');
    }

    public static function maxKb(): int
    {
        return (int) config('builder.uploads.max_kb', 10240);
    }

    /** @return array<int, string> */
    public static function extensions(): array
    {
        return config('builder.uploads.extensions', []);
    }

    public static function accept(): string
    {
        return implode(',', array_map(fn ($e) => '.'.$e, self::extensions()));
    }

    /**
     * Guarda el archivo y devuelve lo que se persiste como valor de respuesta.
     *
     * @return array{name: string, path: string, size: int}
     */
    public static function store(Survey $survey, UploadedFile $archivo): array
    {
        $carpeta = trim(config('builder.uploads.directory', 'survey-files'), '/').'/'.$survey->id;

        // Nombre aleatorio: el que mando el usuario no toca el sistema de archivos
        $nombreEnDisco = Str::uuid()->toString().'.'.strtolower($archivo->getClientOriginalExtension());

        $path = $archivo->storeAs($carpeta, $nombreEnDisco, self::disk());

        return [
            'name' => mb_substr($archivo->getClientOriginalName(), 0, 180),
            'path' => $path,
            'size' => $archivo->getSize(),
        ];
    }

    /**
     * Lee el valor guardado de una respuesta de archivo.
     *
     * @return array{name: string, path: string, size: int}|null
     */
    public static function decode(?string $valor): ?array
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $datos = json_decode($valor, true);

        return isset($datos['path'], $datos['name']) ? $datos : null;
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024).' KB';
        }

        return round($bytes / 1048576, 1).' MB';
    }

    /** Borra los archivos de una encuesta entera. */
    public static function deleteForSurvey(Survey $survey): void
    {
        $carpeta = trim(config('builder.uploads.directory', 'survey-files'), '/').'/'.$survey->id;

        Storage::disk(self::disk())->deleteDirectory($carpeta);
    }
}
