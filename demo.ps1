param([switch]$KhongReset)

$ErrorActionPreference = 'Stop'
$previousEnv = $env:APP_ENV
$previousDb = $env:DB_DATABASE
Push-Location -LiteralPath $PSScriptRoot
try {
    if ((Test-Path -LiteralPath 'bootstrap/cache/config.php') -or $env:APP_CONFIG_CACHE) {
        throw 'Cached configuration is unsafe for demo mode.'
    }
    $env:APP_ENV = 'demo'
    if (!(Test-Path -LiteralPath '.env.demo')) {
        Copy-Item -LiteralPath '.env.demo.example' -Destination '.env.demo'
    }
    foreach ($path in @('.env.demo', 'database', 'database/demo.sqlite')) {
        if (Test-Path -LiteralPath $path) {
            $item = Get-Item -Force -LiteralPath $path
            if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $item.LinkType) {
                throw "Refusing linked demo path $path"
            }
        }
    }
    if (!(Test-Path -LiteralPath 'database/demo.sqlite')) {
        New-Item -ItemType File -Path 'database/demo.sqlite' | Out-Null
    }
    if (Select-String -LiteralPath '.env.demo' -Pattern '^APP_KEY=\s*$' -Quiet) {
        php artisan key:generate --env=demo --force
        if ($LASTEXITCODE -ne 0) { throw 'Could not generate the demo key.' }
    }

    $options = @('demo:prepare', '--env=demo')
    if ($KhongReset) { $options += '--keep' }
    php artisan @options
    if ($LASTEXITCODE -ne 0) { throw 'Demo database verification or migration failed.' }
    $env:DB_DATABASE = (Resolve-Path -LiteralPath 'database/demo.sqlite').ProviderPath
    if (!(Test-Path -LiteralPath 'public/storage')) {
        php artisan storage:link --env=demo
        if ($LASTEXITCODE -ne 0) { throw 'Could not link public storage.' }
    }
    if (!(Test-Path -LiteralPath 'public/build/manifest.json')) {
        npm.cmd run build
        if ($LASTEXITCODE -ne 0) { throw 'Asset build failed.' }
    }
    php artisan serve --env=demo --no-reload --host=127.0.0.1 --port=8088 --tries=1
    if ($LASTEXITCODE -ne 0) { throw 'Demo server stopped.' }
} finally {
    $env:APP_ENV = $previousEnv
    $env:DB_DATABASE = $previousDb
    Pop-Location
}
