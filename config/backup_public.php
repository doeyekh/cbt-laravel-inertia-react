<?php

/*
|--------------------------------------------------------------------------
| Profil Backup: Database + File Publik
|--------------------------------------------------------------------------
|
| Profil ini dipakai oleh `backup:run --config=backup_public`. Hanya berkas
| unggahan publik yang dicadangkan (gambar/audio soal, foto siswa, logo
| sekolah), tanpa kode aplikasi, vendor, maupun berkas build.
|
*/

$config = require __DIR__.'/backup.php';

$config['backup']['source']['files']['include'] = array_values(
    $config['public_files']['roots']
);

return $config;
