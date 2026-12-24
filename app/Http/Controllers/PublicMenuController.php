<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Contracts\View\View;

class PublicMenuController extends Controller
{
    /**
     * Read-only menu for visitors who have not scanned a table QR.
     */
    public function __invoke(): View
    {
        return view('customer.public-menu', ['categories' => Category::forMenu()->get()]);
    }
}
