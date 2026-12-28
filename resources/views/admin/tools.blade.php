@php($language = app()->isLocale('ar') ? 'en' : 'ar')
<div class="dw-tools">
    <a href="{{ url('/') }}"><x-heroicon-o-arrow-top-right-on-square/> {{ __('admin.website') }}</a>
    @auth
        <a href="{{ route('profile.show') }}">{{ app()->isLocale('ar') ? 'إعدادات الحساب' : 'Account settings' }}</a>
    @else
        <a href="{{ route('password.request') }}">{{ app()->isLocale('ar') ? 'نسيت كلمة المرور؟' : 'Forgot password?' }}</a>
    @endauth
    <button type="button" lang="{{ $language }}" onclick="document.cookie='dw_language={{ $language }};path=/;max-age=31536000;SameSite=Lax';location.reload()">
        <x-heroicon-o-globe-alt/> {{ $language === 'en' ? 'English' : 'العربية' }}
    </button>
</div>
