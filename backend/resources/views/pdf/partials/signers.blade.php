@foreach (array_chunk($signers, 2) as $pair)
<table>
    <tr><td class="space"></td><td class="gap"></td><td class="{{ isset($pair[1]) ? 'space' : '' }}"></td></tr>
    <tr>
        @foreach ([$pair[0], null, $pair[1] ?? null] as $signer)
        <td class="{{ $signer ? 'signer' : 'gap' }}">@if ($signer)<strong>{{ $signer[1] }}</strong><div class="muted">{{ $signer[0] }}</div>@if ($date ?? false)<div class="date">Lugar y fecha:</div>@endif @endif</td>
        @endforeach
    </tr>
</table>
@endforeach
