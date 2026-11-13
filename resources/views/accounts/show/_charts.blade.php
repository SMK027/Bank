@php
    $__hasActivity = !empty($chartData['expenses']) || count(array_unique(array_column($chartData['balance'] ?? [], 'b'))) > 1;
@endphp
@if (!empty($chartData) && $__hasActivity)
<section class="card mt-2 card-static acct-charts" aria-labelledby="charts-title"
         data-charts='@json($chartData)' data-currency="{{ $account['currency'] }}">
    <div class="card-header">
        <h3 id="charts-title"><i class="bi bi-graph-up" aria-hidden="true"></i> Analyse</h3>
        <div class="seg" role="group" aria-label="Période">
            <button type="button" class="seg__btn" data-period="30" aria-pressed="true">30 jours</button>
            <button type="button" class="seg__btn" data-period="90" aria-pressed="false">90 jours</button>
        </div>
    </div>
    <div class="card-body acct-charts__grid">
        <figure class="chart">
            <figcaption class="chart__title">Évolution du solde <span class="chart__sub" data-role="balance-delta"></span></figcaption>
            <div class="chart__plot" data-role="balance-plot"></div>
            <details class="chart__table">
                <summary>Voir les données</summary>
                <div class="table-responsive"><table class="table table-sm"><thead><tr><th scope="col">Jour</th><th scope="col" class="amount">Solde ({{ $account['currency'] }})</th></tr></thead><tbody data-role="balance-rows"></tbody></table></div>
            </details>
        </figure>
        <figure class="chart">
            <figcaption class="chart__title">Dépenses par catégorie <span class="chart__sub" data-role="expense-total"></span></figcaption>
            <ol class="bars" data-role="expense-bars"></ol>
            <p class="empty-inline" data-role="expense-empty" hidden><i class="bi bi-check2-circle" aria-hidden="true"></i> Aucune dépense sur la période.</p>
        </figure>
    </div>
</section>
@push('scripts')
    <script src="/js/charts.js?v={{ filemtime(public_path('js/charts.js')) }}"></script>
@endpush
@endif
