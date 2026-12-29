<?php

namespace App\Http\Controllers;

use App\Models\Configuracao;

class HomeController extends Controller
{
    public function index()
    {
        $config = Configuracao::first();

        return view('welcome', compact('config'));
    }
}