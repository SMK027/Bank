@extends('layouts.main')

@section('content')
<div class="page-header">
    <div>
        <h1><i class="bi bi-percent"></i> Intérêts {!! (int) $interest['year'] !!}</h1>
        <p class="page-description">
            Compte « {{ $account['name'] }} » — confirmation du versement
        </p>
    </div>
    <a href="/interests" class="btn btn-outline btn-sm">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

<div class="card" style="max-width:600px;margin:0 auto;">
    <div class="card-body">

        <table class="table" style="margin-bottom:1.5rem;">
            <tbody>
                <tr>
                    <td class="text-muted">Solde actuel du compte</td>
                    <td>
                        <strong>{!! fmt_amount_smart($balance) !!} {{ $account['currency'] }}</strong>
                        @if (abs($balance) >= 1_000_000)
                            <br><small class="text-muted" style="font-size:0.75em;">{!! number_format($balance, 2, ',', ' ') !!} {{ $account['currency'] }}</small>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="text-muted">Taux annuel appliqué</td>
                    @php $ratePct = (float) $interest['rate'] * 100; @endphp
                    <td>
                        {!! number_format($ratePct, 2, ',', ' ') !!}&nbsp;%
                        @if ($ratePct >= 1_000_000)
                            <br><small class="text-muted" style="font-size:0.75em;">{!! fmt_amount_smart($ratePct) !!}&nbsp;%</small>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="text-muted">{!! $isDebit ? 'Frais calculés (prorata ' . (int) $interest['year'] . ')' : 'Intérêts calculés (prorata ' . (int) $interest['year'] . ')' !!}</td>
                    @php $calcAmt = (float) $interest['calculated_amount']; @endphp
                    <td>
                        <strong class="{!! $isDebit ? 'text-danger' : 'text-success' !!}">
                            {!! fmt_amount_smart($calcAmt) !!} {{ $account['currency'] }}
                        </strong>
                        @if (abs($calcAmt) >= 1_000_000)
                            <br><small class="text-muted" style="font-size:0.75em;">{!! number_format($calcAmt, 2, ',', ' ') !!} {{ $account['currency'] }}</small>
                        @endif
                    </td>
                </tr>
                @if (!$isDebit)
                <tr>
                    <td class="text-muted">Maximum théorique autorisé</td>
                    @php $maxAmt = (float) $interest['max_amount']; @endphp
                    <td>
                        {!! fmt_amount_smart($maxAmt) !!} {{ $account['currency'] }}
                        @if ($maxAmt >= 1_000_000)
                            <br><small class="text-muted" style="font-size:0.75em;">{!! number_format($maxAmt, 2, ',', ' ') !!} {{ $account['currency'] }}</small>
                        @endif
                    </td>
                </tr>
                @endif
            </tbody>
        </table>

        <form method="POST" action="/interests/{!! (int) $interest['id'] !!}/confirm" id="interest-form">
            @csrf
            <input type="hidden" name="choice" id="choice-input" value="yes">

            <p style="font-size:1.05rem;margin-bottom:1rem;">
                {!! $isDebit ? 'Le montant à débiter' : 'Le montant calculé' !!}
                (<strong>{!! fmt_amount_smart($calcAmt) !!} {{ $account['currency'] }}</strong>)
                vous convient-il ?
            </p>

            <div style="display:flex;gap:0.75rem;margin-bottom:1.25rem;">
                <button type="button" id="btn-yes" class="btn {!! $isDebit ? 'btn-danger' : 'btn-success' !!}" style="flex:1;" onclick="chooseYes()">
                    <i class="bi bi-check-lg"></i> {!! $isDebit ? 'Oui, débiter ce montant' : 'Oui, verser ce montant' !!}
                </button>
                <button type="button" id="btn-no" class="btn btn-outline" style="flex:1;" onclick="chooseNo()">
                    <i class="bi bi-pencil"></i> Non, modifier
                </button>
            </div>

            <div id="custom-section" style="display:none;">
                <div class="form-group">
                    <label for="custom_amount" class="form-label">
                        {!! $isDebit ? 'Montant du débit' : 'Montant des intérêts' !!} ({{ $account['currency'] }})
                    </label>
                    <input type="number" id="custom_amount" name="custom_amount" class="form-control"
                           min="0.01" step="0.01"
                           @if (!$isDebit)max="{!! htmlspecialchars((string) $interest['max_amount'], ENT_QUOTES) !!}"@endif
                           placeholder="{!! htmlspecialchars(number_format(abs((float) $interest['calculated_amount']), 2, '.', ''), ENT_QUOTES) !!}">
                    @if (!$isDebit)
                    <span class="form-hint">
                        Maximum autorisé :
                        <strong>{!! fmt_amount_smart((float) $interest['max_amount']) !!} {{ $account['currency'] }}</strong>
                        @if ((float) $interest['max_amount'] >= 1_000_000)
                            <br>{!! number_format((float) $interest['max_amount'], 2, ',', ' ') !!} {{ $account['currency'] }}
                        @endif
                    </span>
                    @endif
                </div>
                <button type="submit" class="btn btn-primary btn-block">
                    <i class="bi bi-check-lg"></i> {!! $isDebit ? 'Débiter ce montant' : 'Verser ces intérêts' !!}
                </button>
            </div>
        </form>

    </div>
</div>

<script>
function chooseYes() {
    document.getElementById('choice-input').value = 'yes';
    document.getElementById('interest-form').submit();
}
function chooseNo() {
    document.getElementById('choice-input').value = 'no';
    document.getElementById('btn-yes').className = 'btn btn-outline';
    document.getElementById('btn-yes').style.flex = '1';
    document.getElementById('btn-no').className = 'btn btn-primary';
    document.getElementById('btn-no').style.flex = '1';
    document.getElementById('custom-section').style.display = '';
    document.getElementById('custom_amount').focus();
}
</script>
@endsection
