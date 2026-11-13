<script>
function computeUpgradeCost(baseCost, ownedQuantity, qty, growth) {
    let total = 0;
    for (let i = 0; i < qty; i++) {
        const nextOwned = ownedQuantity + i;
        const unitCost = baseCost * (1 + (nextOwned * growth));
        total += unitCost;
    }
    return total;
}

function formatCurrency(value) {
    return new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'EUR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(value);
}

function attachUpgradeTotalCalculation() {
    const qtyInputs = document.querySelectorAll('.event-upgrade-qty');
    qtyInputs.forEach((input) => {
        const key = input.dataset.upgradeKey;
        const form = input.closest('form[data-upgrade-form]');
        if (!form || !key) {
            return;
        }

        const baseCost = Number(form.dataset.baseCost || 0);
        const owned = Number(form.dataset.owned || 0);
        const growth = Number(form.dataset.growth || 0);
        const unitPriceLabel = document.querySelector('.event-upgrade-unit-price[data-upgrade-key="' + key + '"]');
        const totalLabel = document.querySelector('.event-upgrade-total[data-upgrade-key="' + key + '"]');

        const update = () => {
            const qty = Math.max(1, Number(input.value || 1));
            const currentUnitCost = baseCost * (1 + ((owned + (qty - 1)) * growth));
            const total = computeUpgradeCost(baseCost, owned, qty, growth);

            if (unitPriceLabel) {
                unitPriceLabel.textContent = formatCurrency(currentUnitCost);
            }

            if (totalLabel) {
                totalLabel.innerHTML = 'Total estimé : <strong>' + formatCurrency(total) + '</strong>';
            }
        };

        input.addEventListener('input', update);
        input.addEventListener('change', update);
        update();
    });
}

function attachLevelUpgradeCalculation() {
    const inputs = document.querySelectorAll('.level-count-input');
    inputs.forEach((input) => {
        const key = input.dataset.upgradeKey;
        const output = document.querySelector('.level-up-total-price[data-upgrade-key="' + key + '"]');
        if (!output || !key) {
            return;
        }

        const update = () => {
            const currentLevel = Number(input.dataset.currentLevel || 1);
            const baseCost = Number(input.dataset.baseCost || 0);
            const levelCount = Math.max(1, Number(input.value || 1));
            let total = 0;
            for (let i = 0; i < levelCount; i++) {
                const level = currentLevel + i;
                total += baseCost * (1 + (level * 0.85));
            }
            output.textContent = formatCurrency(total);
        };

        input.addEventListener('input', update);
        input.addEventListener('change', update);
        update();
    });
}

function openUpgradeModal(targetSelector) {
    let modal = document.querySelector(targetSelector);
    if (!modal) {
        const templateSelector = targetSelector.replace('#level-up-modal-', '#level-up-template-');
        const template = document.querySelector(templateSelector);
        if (!template || !template.content) {
            return;
        }

        modal = template.content.firstElementChild.cloneNode(true);
        document.body.appendChild(modal);
        attachLevelUpgradeCalculation();
    }

    modal.classList.remove('d-none');
    modal.classList.add('is-open');
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden', 'false');
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.level-up-trigger').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            const target = button.dataset.modalTarget;
            if (!target) {
                return;
            }
            openUpgradeModal(target);
        });
    });

    document.addEventListener('click', function (event) {
        const closeButton = event.target.closest('[data-bs-dismiss="modal"]');
        if (!closeButton) {
            return;
        }

        const modal = closeButton.closest('.modal');
        if (!modal) {
            return;
        }

        modal.classList.remove('is-open');
        modal.classList.add('d-none');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    });

    attachUpgradeTotalCalculation();
    attachLevelUpgradeCalculation();
});
</script>
