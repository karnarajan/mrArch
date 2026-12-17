Hello{{ $invite->name ? ' '.$invite->name : '' }},

{{ $inviter }} has invited you to join {{ $company }} on Mr. Arch as {{ config('mrarch.roles.'.$invite->role) }}.

Open this link to set your password and get started:
{{ $link }}

The link works for 7 days.

Mr. Arch
