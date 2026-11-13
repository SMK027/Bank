@extends('layouts.main')

@section('content')
<div class="page-header">
    <div>
        <h1><i class="bi bi-person-lines-fill" aria-hidden="true"></i> Bénéficiaires</h1>
        <p class="page-description">Vos amis enregistrés pour leur virer de l'argent en deux clics.</p>
    </div>
    <a href="/transfers/create" class="btn btn-primary"><i class="bi bi-arrow-left-right" aria-hidden="true"></i> Faire un virement</a>
</div>

<div class="benef-layout">
    <section class="card card-static" aria-labelledby="benef-list-title">
        <div class="card-header"><h3 id="benef-list-title"><i class="bi bi-people" aria-hidden="true"></i> Mon carnet</h3></div>
        <div class="card-body">
            @if (empty($beneficiaries))
                <p class="empty-inline"><i class="bi bi-info-circle" aria-hidden="true"></i> Aucun bénéficiaire pour l'instant.</p>
            @else
                <ul class="benef-list">
                    @foreach ($beneficiaries as $b)
                        <li class="benef-row">
                            <span class="tb-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($b['username'], 0, 1)) }}</span>
                            <div class="benef-row__main">
                                <strong>{{ $b['label'] ?: $b['username'] }}</strong>
                                <small>
                                    @if ($b['label'])<span>{{ $b['username'] }} · </span>@endif
                                    @if ($b['receiving_account'])
                                        Reçoit en {{ $b['receiving_account']['currency'] }}
                                    @else
                                        <span class="text-warning"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Aucun compte de réception actif</span>
                                    @endif
                                </small>
                            </div>
                            @if ($b['receiving_account'])
                                <a href="/transfers/create?beneficiary={{ (int) $b['beneficiary_user_id'] }}" class="btn btn-sm btn-primary">Virer</a>
                            @endif
                            <form method="POST" action="/beneficiaries/{{ (int) $b['id'] }}/delete">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Retirer {{ $b['label'] ?: $b['username'] }}"
                                        onclick="return confirm('Retirer {{ addslashes($b['label'] ?: $b['username']) }} de vos bénéficiaires ?')">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="card card-static" aria-labelledby="benef-add-title">
        <div class="card-header"><h3 id="benef-add-title"><i class="bi bi-person-plus" aria-hidden="true"></i> Ajouter</h3></div>
        <div class="card-body">
            @if (empty($candidates))
                <p class="empty-inline"><i class="bi bi-info-circle" aria-hidden="true"></i> Tous vos amis sont déjà dans le carnet.</p>
                <p class="text-muted text-small mt-05">Seuls vos <a href="/friends">amis</a> peuvent devenir bénéficiaires.</p>
            @else
                <form method="POST" action="/beneficiaries">
                    @csrf
                    <div class="form-group">
                        <label for="friend_id" class="form-label">Ami</label>
                        <select id="friend_id" name="friend_id" class="form-control" required>
                            <option value="">— Choisir —</option>
                            @foreach ($candidates as $f)
                                <option value="{{ (int) $f['friend_id'] }}">{{ $f['friend_username'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="label" class="form-label">Libellé <span class="label-hint">(facultatif)</span></label>
                        <input type="text" id="label" name="label" class="form-control" maxlength="80" placeholder="Ex : Colocation, Maman…">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block"><i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter au carnet</button>
                </form>
                <p class="text-muted text-small mt-075">L'argent est versé sur le compte courant principal de votre ami.</p>
            @endif
        </div>
    </section>
</div>
@endsection
