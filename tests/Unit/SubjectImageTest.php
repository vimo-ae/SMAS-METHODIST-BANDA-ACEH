<?php

use App\Support\SubjectImage;
use Tests\TestCase;

uses(TestCase::class);

it('resolves all supported subject names and codes to their matching assets', function () {
    $subjects = [
        ['Matematika', 'MTK', 'matematika.jpg'],
        ['Fisika', 'FIS', 'fisika.jpg'],
        ['Biologi', 'BIO', 'biologi.jpg'],
        ['Kimia', 'KIM', 'kimia.jpg'],
        ['Bahasa Indonesia', 'BIN', 'indonesia.jpg'],
        ['Bahasa Inggris', 'BIG', 'inggris.svg'],
        ['Informatika', 'TIK', 'informatika.jpg'],
        ['Sejarah', 'SEJ', 'sejarah.svg'],
        ['Geografi', 'GEO', 'geografi.svg'],
        ['Ekonomi', 'EKO', 'ekonomi.svg'],
        ['Sosiologi', 'SOS', 'sosiologi.svg'],
        ['Pendidikan Agama Kristen', 'AGM', 'agama.svg'],
        ['Pendidikan Jasmani', 'PJOK', 'pjok.svg'],
        ['Seni Budaya', 'SBD', 'seni-budaya.svg'],
        ['Pendidikan Pancasila', 'PKN', 'ppkn.svg'],
    ];

    foreach ($subjects as [$name, $code, $file]) {
        expect(SubjectImage::urlFor($name, $code))
            ->toContain('/images/subjects/' . $file);
    }
});

it('returns no subject image for an unknown mapel', function () {
    expect(SubjectImage::urlFor('Mata Pelajaran Tidak Dikenal', 'XYZ'))
        ->toBeNull();
});
