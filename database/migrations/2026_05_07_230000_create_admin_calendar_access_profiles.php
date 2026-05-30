<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_calendar_access_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 120)->unique();
            $table->string('name', 191);
            $table->text('description')->nullable();
            $table->boolean('can_read_own')->default(false);
            $table->boolean('can_write_own')->default(false);
            $table->boolean('can_read_team')->default(false);
            $table->boolean('can_write_team')->default(false);
            $table->boolean('can_read_sector')->default(false);
            $table->boolean('can_write_sector')->default(false);
            $table->boolean('can_read_all')->default(false);
            $table->boolean('can_write_all')->default(false);
            $table->timestampsTz();
        });

        $now = now();
        $profiles = [
            [
                'code' => 'own_read_write',
                'name' => 'Propria conta: leitura e escrita',
                'description' => 'Le e executa acoes apenas para a propria conta Outlook.',
                'can_read_own' => true,
                'can_write_own' => true,
            ],
            [
                'code' => 'own_read_only',
                'name' => 'Propria conta: somente leitura',
                'description' => 'Le apenas a propria conta Outlook.',
                'can_read_own' => true,
            ],
            [
                'code' => 'own_write_team_sector_read',
                'name' => 'Propria escrita + equipe/setor leitura',
                'description' => 'Le e escreve na propria conta; visualiza equipe e setor resolvidos.',
                'can_read_own' => true,
                'can_write_own' => true,
                'can_read_team' => true,
                'can_read_sector' => true,
            ],
            [
                'code' => 'own_write_team_sector_write',
                'name' => 'Propria/equipe/setor: leitura e escrita',
                'description' => 'Le e executa acoes na propria conta, equipe e setor resolvidos.',
                'can_read_own' => true,
                'can_write_own' => true,
                'can_read_team' => true,
                'can_write_team' => true,
                'can_read_sector' => true,
                'can_write_sector' => true,
            ],
        ];

        foreach ($profiles as $profile) {
            DB::table('admin_calendar_access_profiles')->insert(array_merge([
                'id' => (string) Str::uuid(),
                'can_read_own' => false,
                'can_write_own' => false,
                'can_read_team' => false,
                'can_write_team' => false,
                'can_read_sector' => false,
                'can_write_sector' => false,
                'can_read_all' => false,
                'can_write_all' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], $profile));
        }

    }

    public function down(): void
    {
        Schema::dropIfExists('admin_calendar_access_profiles');
    }
};
