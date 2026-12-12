<div class="label">{{ $role }}</div>
<strong>{{ $party['name'] }}</strong>
@if ($party['tax_id'])<div>{{ $idLabel }}: {{ $party['tax_id'] }}</div>@endif
@if ($party['address'])<div>{{ $party['address'] }}</div>@endif
@if ($party['email'] || $party['phone'])<div>{{ collect([$party['email'], $party['phone']])->filter()->join(' · ') }}</div>@endif
