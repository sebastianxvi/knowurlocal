KNOWURLOCAL

You're invited to KNOWURLOCAL as a {{ $roleLabel ?? 'Administrator' }}.
@if (!empty($agencyName))
You've been invited to manage {{ $agencyName }}. Your access is limited to this agency.
@else
Complete your administrator registration using this link:
@endif

Complete registration: {{ $link }}

This invitation expires in 24 hours. If you weren't expecting it, ignore this email.
