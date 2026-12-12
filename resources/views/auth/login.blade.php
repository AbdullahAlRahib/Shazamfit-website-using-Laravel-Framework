@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card bg-black text-white border-danger shadow-lg mt-5">
            <div class="card-header border-danger text-center">
                <h3 class="fw-bold text-danger">LOGIN TO <span class="text-white">SHAZAM FIT</span></h3>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="{{ route('login') }}">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control bg-dark text-white border-secondary" required autofocus>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" id="password" name="password" class="form-control bg-dark text-white border-secondary" required>
                        
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="togglePass" onclick="togglePassword()">
                            <label class="form-check-label text-secondary" for="togglePass">Show Password</label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-danger w-100 fw-bold py-2 mb-3">LOGIN</button>

                    <div class="text-center">
                        @if (Route::has('password.request'))
                            <a class="text-secondary text-decoration-none small d-block mb-2" href="{{ route('password.request') }}">
                                Forgot your password?
                            </a>
                        @endif
                        <a class="text-danger text-decoration-none small d-block" href="{{ route('register') }}">
                            Don't have an account? Sign Up
                        </a>
                    </div>

                    <hr class="border-secondary">

                    <button type="button" class="btn btn-outline-light w-100 mb-2">
                         <a href="{{ route('google.login') }}" class="btn btn-outline-light w-100">
                            <img src="https://www.gstatic.com/images/branding/product/1x/gsa_512dp.png" width="20" class="me-2">
                            Login with Google
                        </a>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function togglePassword() {
    let x = document.getElementById("password");
    x.type = x.type === "password" ? "text" : "password";
}
</script>
@endsection