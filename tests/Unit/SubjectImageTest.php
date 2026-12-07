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
        ['Bahasa Inggris', 'BIG', 'inggris.png'],
        ['Informatika', 'TIK', 'informatika.jpg'],
        ['Sejarah', 'SEJ', 'sejarah.png'],
        ['Geografi', 'GEO', 'geografi.png'],
        ['Ekonomi', 'EKO', 'ekonomi.png'],
        ['Sosiologi', 'SOS', 'sosiologi.png'],
        ['Pendidikan Agama Kristen', 'AGM', 'agama.png'],
        ['Pendidikan Jasmani', 'PJOK', 'pjok.png'],
        ['Seni Budaya', 'SBD', 'seni-budaya.png'],
        ['Pendidikan Pancasila', 'PKN', 'ppkn.png'],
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
