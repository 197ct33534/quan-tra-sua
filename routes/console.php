<?php

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:create', function () {
    $data = [
        'name' => $this->ask('Họ tên'),
        'email' => $this->ask('Email'),
        'phone' => RegisterRequest::normalizePhone((string) $this->ask('Số điện thoại')),
        'password' => $this->secret('Mật khẩu'),
        'password_confirmation' => $this->secret('Nhập lại mật khẩu'),
    ];
    $request = new RegisterRequest;
    $validator = Validator::make($data, ['password' => 'required|string|min:8|confirmed'] + $request->rules(), [], $request->attributes());
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }
    User::create(collect($data)->except('password_confirmation')->all() + ['role' => 'admin']);
    $this->info('Đã tạo tài khoản quản trị. Đăng nhập tại '.route('login'));

    return 0;
})->purpose('Tạo tài khoản quản trị cho quán');

Artisan::command('demo:prepare {--keep}', function () {
    $path = base_path('database/demo.sqlite');
    $database = config('database.connections.sqlite.database');
    if (! app()->environment('demo') || app()->configurationIsCached() ||
        app()->environmentFile() !== '.env.demo' || ! config('app.key') ||
        config('database.default') !== 'sqlite' || config('database.connections.sqlite.driver') !== 'sqlite' ||
        config('database.connections.sqlite.url') || ! is_file($path) || is_link($path) ||
        ! is_string($database) || realpath($database) !== realpath($path) ||
        DB::connection('sqlite')->getDatabaseName() !== $database) {
        $this->error('Chỉ chạy demo với database/demo.sqlite và .env.demo.');

        return 1;
    }
    $options = ['--database' => 'sqlite', '--force' => true];
    if ($this->option('keep')) {
        return $this->call('migrate', $options);
    }

    return $this->call('migrate:fresh', $options + ['--seed' => true, '--seeder' => DemoSeeder::class]);
})->purpose('Chuẩn bị SQLite cho Tiệm Nắng');
