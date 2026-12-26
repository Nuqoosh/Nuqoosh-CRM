@component('mail::message')
# Welcome to {{ config('app.name') }}

Hello {{ $userName }},

Your CRM account has been created successfully. You can now sign in using the email address below.

**Email:** {{ $emailAddress }}

**Role:** {{ $roleName }}

@if(count($companyNames))
**Company access:**
@foreach($companyNames as $companyName)
- {{ $companyName }}
@endforeach
@endif

@component('mail::button', ['url' => $loginUrl])
Sign in to your account
@endcomponent

For your security, your password is not included in this email. Use the password provided to you by your administrator. If you need help signing in, please contact your administrator.

Regards,
{{ config('app.name') }}
@endcomponent
