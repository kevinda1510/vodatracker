<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account · VODA Content Tracker</title>
    <link rel="stylesheet" href="{{ asset('css/content-tracker.css') }}">
</head>
<body>
<main class="auth-card">
    <h1>Create your account</h1>
    <p>Each account can only access its own content and statistics.</p>
    @if ($errors->any())
        <div class="notice error">{{ $errors->first() }}</div>
    @endif
    <form method="post" action="{{ route('register.store') }}">
        @csrf
        <label>Name <input type="text" name="name" value="{{ old('name') }}" required autofocus></label>
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
        <label>Password <input type="password" name="password" minlength="12" required></label>
        <label>Confirm password <input type="password" name="password_confirmation" minlength="12" required></label>
        <button type="submit">Create account</button>
    </form>
    <p>Already registered? <a href="{{ route('login') }}">Sign in</a></p>
</main>
</body>
</html>
