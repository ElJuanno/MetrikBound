<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Catalogo de fuentes del builder
    |--------------------------------------------------------------------------
    |
    | Fuente unica de verdad. Lo consumen:
    |   - layouts/builder.blade.php  (URL de Google Fonts + window.__BUILDER_FONTS__)
    |   - surveys/public/*.blade.php (misma URL, para que la encuesta publicada
    |     se vea igual que en el editor)
    |   - resources/js/builder/config.js (via window.__BUILDER_FONTS__)
    |
    | Agregar una fuente aqui la habilita en todas partes. 'google' es la
    | familia tal como la espera la API de Google Fonts; null para las que ya
    | provee el sistema.
    |
    */

    'fonts' => [
        ['key' => 'system', 'name' => 'Sistema', 'google' => null, 'css' => 'Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial'],
        ['key' => 'inter', 'name' => 'Inter', 'google' => 'Inter', 'css' => 'Inter, ui-sans-serif, system-ui'],
        ['key' => 'poppins', 'name' => 'Poppins', 'google' => 'Poppins', 'css' => 'Poppins, ui-sans-serif'],
        ['key' => 'montserrat', 'name' => 'Montserrat', 'google' => 'Montserrat', 'css' => 'Montserrat, ui-sans-serif'],
        ['key' => 'roboto', 'name' => 'Roboto', 'google' => 'Roboto', 'css' => 'Roboto, ui-sans-serif'],
        ['key' => 'opensans', 'name' => 'Open Sans', 'google' => 'Open Sans', 'css' => '"Open Sans", ui-sans-serif'],
        ['key' => 'lato', 'name' => 'Lato', 'google' => 'Lato', 'css' => 'Lato, ui-sans-serif'],
        ['key' => 'nunito', 'name' => 'Nunito', 'google' => 'Nunito', 'css' => 'Nunito, ui-sans-serif'],
        ['key' => 'raleway', 'name' => 'Raleway', 'google' => 'Raleway', 'css' => 'Raleway, ui-sans-serif'],
        ['key' => 'worksans', 'name' => 'Work Sans', 'google' => 'Work Sans', 'css' => '"Work Sans", ui-sans-serif'],
        ['key' => 'dmsans', 'name' => 'DM Sans', 'google' => 'DM Sans', 'css' => '"DM Sans", ui-sans-serif'],
        ['key' => 'manrope', 'name' => 'Manrope', 'google' => 'Manrope', 'css' => 'Manrope, ui-sans-serif'],
        ['key' => 'sourcesans', 'name' => 'Source Sans 3', 'google' => 'Source Sans 3', 'css' => '"Source Sans 3", ui-sans-serif'],
        ['key' => 'mulish', 'name' => 'Mulish', 'google' => 'Mulish', 'css' => 'Mulish, ui-sans-serif'],
        ['key' => 'rubik', 'name' => 'Rubik', 'google' => 'Rubik', 'css' => 'Rubik, ui-sans-serif'],
        ['key' => 'merriweather', 'name' => 'Merriweather', 'google' => 'Merriweather', 'css' => 'Merriweather, ui-serif, Georgia'],
        ['key' => 'playfair', 'name' => 'Playfair Display', 'google' => 'Playfair Display', 'css' => '"Playfair Display", ui-serif, Georgia'],
        ['key' => 'ptserif', 'name' => 'PT Serif', 'google' => 'PT Serif', 'css' => '"PT Serif", ui-serif, Georgia'],
        ['key' => 'jetbrains', 'name' => 'JetBrains Mono', 'google' => 'JetBrains Mono', 'css' => '"JetBrains Mono", ui-monospace'],
        ['key' => 'firacode', 'name' => 'Fira Code', 'google' => 'Fira Code', 'css' => '"Fira Code", ui-monospace'],
    ],

    /*
    | Pesos que se piden a Google Fonts para cada familia. Menos pesos = menos
    | bytes; el builder usa 400-800 para titulos y etiquetas.
    */
    'font_weights' => [400, 500, 600, 700, 800],

    /*
    |--------------------------------------------------------------------------
    | Subida de archivos
    |--------------------------------------------------------------------------
    |
    | Los archivos los suben personas anonimas, asi que van al disco PRIVADO y
    | se sirven por una ruta que verifica propiedad. Nunca a public/: ahi un
    | .html o un .svg subido se serviria desde nuestro dominio y podria
    | ejecutar scripts con nuestras cookies.
    |
    | La lista es blanca a proposito: enumerar lo prohibido siempre deja algo
    | afuera.
    |
    */

    'uploads' => [
        'disk' => 'local',
        'directory' => 'survey-files',
        'max_kb' => 10240,
        'extensions' => [
            'pdf', 'doc', 'docx', 'odt', 'rtf', 'txt',
            'xls', 'xlsx', 'ods', 'csv',
            'ppt', 'pptx', 'odp',
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic',
            'zip',
        ],
    ],

];
