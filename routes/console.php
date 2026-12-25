<?php

use App\Http\Requests\RegisterRequest;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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
})->purpose('Chuẩn bị SQLite cho bản demo');

Artisan::command('demo:orders {--new-password : Đổi mật khẩu tài khoản nhân viên dùng thử}', function () {
    if (! app()->environment('demo')) {
        $this->error('Lệnh này tạo đơn giả nên chỉ chạy khi APP_ENV=demo. Sửa .env rồi chạy php artisan config:cache.');

        return 1;
    }
    if (Product::doesntExist()) {
        $this->error('Chưa có món nào. Thêm thực đơn trước rồi chạy lại.');

        return 1;
    }

    [$staff, $password] = DB::transaction(function () {
        $staff = User::firstOrNew(['email' => 'staff@trasua.test']);
        $password = null;
        if (! $staff->exists || $this->option('new-password') || Hash::check('password', $staff->password)) {
            $staff->password = $password = Str::password(14, symbols: false);
        }
        $staff->fill(['name' => $staff->name ?? 'Nhân viên', 'phone' => $staff->phone ?? '0900000003', 'role' => 'staff'])->save();
        (new DemoSeeder)->refreshOrders($staff);

        return [$staff, $password];
    });

    $this->info('Đã tạo 600 đơn mẫu trong 60 ngày gần nhất và 5 mã giảm giá.');
    $this->line('Tài khoản nhân viên cho khách dùng thử: '.$staff->email);
    $this->line($password ? 'Mật khẩu: '.$password.' (chỉ hiện lần này)' : 'Mật khẩu giữ như cũ. Cần đổi thì thêm --new-password.');

    $admin = User::where('email', 'admin@trasua.test')->first();
    if ($admin && Hash::check('password', $admin->password)) {
        $this->warn('admin@trasua.test vẫn dùng mật khẩu "password". Đổi mật khẩu hoặc xóa tài khoản này ngay.');
    }

    return 0;
})->purpose('Tạo hoặc làm mới đơn mẫu trên bản demo đang chạy');
