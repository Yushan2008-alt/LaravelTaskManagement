<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\Concerns\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests, ApiResponse;
}