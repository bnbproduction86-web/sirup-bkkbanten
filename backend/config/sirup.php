<?php

return [
    'agency_name' => 'Balai Kekarantinaan Kesehatan Kelas I Banten',
    'app_name' => 'SIRUP BKK BANTEN',
    'satker_code' => env('SIRUP_SATKER_CODE', '415950'),
    'kl_code' => env('SIRUP_KL_CODE', '24'),
    'eselon_code' => env('SIRUP_ESELON_CODE', '5'),
    'max_upload_kb' => (int) env('SIRUP_MAX_UPLOAD_KB', 10240),
    'allow_multi_budget_per_package' => filter_var(env('SIRUP_ALLOW_MULTI_BUDGET_PER_PACKAGE', true), FILTER_VALIDATE_BOOLEAN),
    'expected_rka_columns' => [
        'thang', 'kdsatker', 'kdkl', 'kdes', 'kdprog', 'kdkeg', 'kdkro', 'kdro',
        'kdkomponen', 'kdsubkomponen', 'kdakun', 'kdsd',
        'header1', 'header2', 'header3', 'header4', 'header5', 'header6',
        'kditem', 'rincian',
        'vol1', 'sat1', 'vol2', 'sat2', 'vol3', 'sat3', 'vol4', 'sat4',
        'totvol', 'satuan', 'hrgsat', 'jmlang',
        'pok1', 'pok2', 'pok3', 'pok4', 'pok5', 'pok6',
        'pok7', 'pok8', 'pok9', 'pok10', 'pok11', 'pok12',
    ],
];
