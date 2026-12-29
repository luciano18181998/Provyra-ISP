<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Parcela paga (Asaas ou boleto) → fila da nota fiscal automática
        \App\Models\AsaasCarne::observe(\App\Observers\PagamentoRecebidoObserver::class);
        \App\Models\BancoBoleto::observe(\App\Observers\PagamentoRecebidoObserver::class);
    }
}
