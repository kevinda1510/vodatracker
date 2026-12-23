<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · VODA Content Tracker</title>
    <link rel="stylesheet" href="{{ asset('css/content-tracker.css') }}">
</head>
<body>
<main class="auth-card">
    <h1>VODA Content Tracker</h1>
    <p>Sign in to manage your tracked content.</p>
    @if ($errors->any())
        <div class="notice error">{{ $errors->first() }}</div>
    @endif
    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
        <label>Password <input type="password" name="password" required></label>
        <label class="inline"><input type="checkbox" name="remember" value="1"> Remember me</label>
        <button type="submit">Sign in</button>
    </form>
    <p>New here? <a href="{{ route('register') }}">Create an account</a></p>
</main>
</body>
</html>
