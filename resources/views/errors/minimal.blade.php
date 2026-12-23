<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-content: center; padding: 1.5rem; background: #cdb6ee; color: #24161f; font: 1.125rem/1.55 'Be Vietnam Pro', system-ui, sans-serif; }
        main { max-width: 34rem; }
        h1 { margin: 0; font-size: clamp(2.25rem, 8vw, 4rem); line-height: 1.12; letter-spacing: -.02em; }
        a { display: inline-block; margin-top: .75rem; padding: .75rem 1.25rem; border-radius: .625rem; background: #24161f; color: #fff; font-weight: 600; text-decoration: none; }
        a:focus-visible { outline: 3px solid #24161f; outline-offset: 3px; }
    </style>
</head>
<body><main><h1>{{ $title }}</h1><p>{{ $message }}</p><a href="{{ $href ?? url('/') }}">{{ $link ?? 'Về trang chủ' }}</a></main></body>
</html>
