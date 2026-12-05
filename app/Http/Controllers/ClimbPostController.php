<?php

namespace App\Http\Controllers;

use App\Models\Climb;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class ClimbPostController extends Controller
{
    public function index(Request $request, Climb $climb): LengthAwarePaginator
    {
        return $climb->posts()
            ->forPublicFeed($request->user('sanctum'))
            ->paginate(20);
    }
}
