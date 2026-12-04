<?php

namespace App\View\Components;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        $navigationUser = Auth::user();
        $navigationUser?->loadMissing('profile');

        return view('layouts.app', compact('navigationUser'));
    }
}
