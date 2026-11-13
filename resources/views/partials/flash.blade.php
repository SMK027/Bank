@if ($flash)
    @if (in_array($flash['type'], ['success', 'info'], true))
        {{-- Confirmation : notification temporaire qui ne décale pas la page --}}
        <div class="toast-container">
            <div class="toast toast-{{ $flash['type'] }}" role="status" aria-live="polite" data-autohide>
                <i class="bi {{ $flash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-info-circle-fill' }}" aria-hidden="true"></i>
                <span>{{ $flash['message'] }}</span>
                <button type="button" class="toast__close" aria-label="Fermer la notification"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
        </div>
    @else
        {{-- Erreur ou avertissement : reste affiché dans la page --}}
        <div class="alert alert-{{ $flash['type'] }}" role="alert">
            <span>{{ $flash['message'] }}</span>
            <button class="alert-close" type="button" aria-label="Fermer" onclick="this.parentElement.remove()">&times;</button>
        </div>
    @endif
@endif
