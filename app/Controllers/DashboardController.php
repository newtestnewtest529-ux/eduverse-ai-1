<?php

namespace App\Controllers;

use CodeIgniter\Controller;

final class DashboardController extends Controller
{
    public function index(): string
    {
        return view('dashboard');
    }
}
