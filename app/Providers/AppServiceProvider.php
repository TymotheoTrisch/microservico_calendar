<?php

namespace App\Providers;

use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $prohibitDestructiveDatabaseCommands = ! $this->app->environment('testing');

        FreshCommand::prohibit($prohibitDestructiveDatabaseCommands);
        RefreshCommand::prohibit($prohibitDestructiveDatabaseCommands);
        ResetCommand::prohibit($prohibitDestructiveDatabaseCommands);
        RollbackCommand::prohibit($prohibitDestructiveDatabaseCommands);
        WipeCommand::prohibit($prohibitDestructiveDatabaseCommands);
    }
}
