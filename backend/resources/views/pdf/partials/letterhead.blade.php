<footer><div>{{ $footer ?? "{$reference} · {$footerText} · Generado el {$generatedAt}" }}</div></footer>
<div class="letterhead"><table><tr>
    <td>
        @if ($logoDataUrl)<img src="{{ $logoDataUrl }}" alt="Logo"><br>@endif
        <strong>{{ $sender ?? $organization->name }}</strong>
        @empty($sender)<div class="muted">{{ collect([$organization->address, $organization->phone])->filter()->join(' · ') }}</div>@endempty
    </td>
    <td class="reference"><strong>{{ $reference }}</strong>@isset($status)<div class="{{ $statusClass ?? 'muted' }}">{{ $status }}</div>@endisset</td>
</tr></table></div>
<h1>{{ $title }}</h1>
