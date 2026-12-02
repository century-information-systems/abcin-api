<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;

abstract class Controller
{
    use ApiResponse;
}
