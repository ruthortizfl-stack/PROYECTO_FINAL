<?php

use Illuminate\Support\Facades\Route;

// La raíz lleva a la documentación interactiva OpenAPI (Scramble)
Route::redirect('/', '/docs/api');
