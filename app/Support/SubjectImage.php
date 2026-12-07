<?php

namespace App\Support;

use Illuminate\Support\Str;

final class SubjectImage
{
    private const SUBJECTS = [
        'matematika' => [
            'names' => ['matematika'],
            'codes' => ['mat', 'math', 'mtk'],
        ],
        'fisika' => [
            'names' => ['fisika'],
            'codes' => ['fis', 'fisika'],
        ],
        'biologi' => [
            'names' => ['biologi'],
            'codes' => ['bio', 'biologi'],
        ],
        'kimia' => [
            'names' => ['kimia'],
            'codes' => ['kim', 'kimia'],
        ],
        'indonesia' => [
            'names' => ['bahasa indonesia', 'indonesia'],
            'codes' => ['bin', 'b indo', 'ind'],
        ],
        'inggris' => [
            'names' => ['bahasa inggris', 'inggris'],
            'codes' => ['big', 'b ing', 'eng', 'english'],
        ],
        'informatika' => [
            'names' => ['informatika', 'teknologi informasi', 'komputer'],
            'codes' => ['inf', 'tik', 'informatika'],
        ],
        'sejarah' => [
            'names' => ['sejarah'],
            'codes' => ['sej', 'sejarah'],
        ],
        'geografi' => [
            'names' => ['geografi'],
            'codes' => ['geo', 'geografi'],
        ],
        'ekonomi' => [
            'names' => ['ekonomi'],
            'codes' => ['eko', 'ekonomi'],
        ],
        'sosiologi' => [
            'names' => ['sosiologi'],
            'codes' => ['sos', 'sosiologi'],
        ],
        'agama' => [
            'names' => ['pendidikan agama', 'agama'],
            'codes' => ['agm', 'agama', 'pai'],
        ],
        'pjok' => [
            'names' => ['pendidikan jasmani', 'penjas', 'pjok', 'olahraga'],
            'codes' => ['pjok', 'penjas', 'pjak'],
        ],
        'seni-budaya' => [
            'names' => ['seni budaya', 'seni'],
            'codes' => ['sbd', 'senbud'],
        ],
        'ppkn' => [
            'names' => ['pendidikan pancasila', 'pancasila', 'ppkn', 'pkn'],
            'codes' => ['ppkn', 'pkn', 'pancasila'],
        ],
    ];

    public static function urlFor(?string $subjectName, ?string $subjectCode = null): ?string
    {
        $name = self::normalize($subjectName);
        $code = self::normalize($subjectCode);

        foreach (self::SUBJECTS as $asset => $identifiers) {
            $nameMatches = false;
            foreach ($identifiers['names'] as $alias) {
                if (str_contains($name, $alias)) {
                    $nameMatches = true;
                    break;
                }
            }
            $codeMatches = in_array($code, $identifiers['codes'], true);

            if (! $nameMatches && ! $codeMatches) {
                continue;
            }

            foreach ([$asset . '.jpg', $asset . '.png'] as $file) {
                if (is_file(public_path('images/subjects/' . $file))) {
                    return asset('images/subjects/' . $file);
                }
            }
        }

        return null;
    }

    private static function normalize(?string $value): string
    {
        $normalized = Str::lower(Str::ascii($value ?? ''));

        return trim((string) preg_replace('/\s+/', ' ', $normalized));
    }
}
