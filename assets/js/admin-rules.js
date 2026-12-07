/**
 * Vanilla JavaScript controller for rule conditions and dynamic tier rows.
 */

document.addEventListener('DOMContentLoaded', function () {
	const ruleTypeSelect = document.getElementById('adrightly_rule_type');
	const applyToSelect = document.getElementById('adrightly_apply_to');
	const tiersTableBody = document.getElementById('adrightly-tier-rows');
	const addTierBtn = document.getElementById('adrightly-add-tier');

	if (!ruleTypeSelect) {
		return;
	}

	function updateRuleTypeVisibility() {
		const type = ruleTypeSelect.value;
		const rowTiers = document.querySelector('.adrightly-row-tiers');
		const rowValue = document.querySelector('.adrightly-row-value');
		const rowSubtotal = document.querySelector('.adrightly-row-subtotal');
		const rowMode = document.querySelector('.adrightly-row-mode');

		if (type === 'bulk_quantity') {
			if (rowTiers) rowTiers.style.display = '';
			if (rowMode) rowMode.style.display = '';
			if (rowValue) rowValue.style.display = 'none';
			if (rowSubtotal) rowSubtotal.style.display = 'none';
		} else if (type === 'cart_subtotal') {
			if (rowTiers) rowTiers.style.display = 'none';
			if (rowMode) rowMode.style.display = '';
			if (rowValue) rowValue.style.display = '';
			if (rowSubtotal) rowSubtotal.style.display = '';
		} else if (type === 'role_discount') {
			if (rowTiers) rowTiers.style.display = 'none';
			if (rowMode) rowMode.style.display = '';
			if (rowValue) rowValue.style.display = '';
			if (rowSubtotal) rowSubtotal.style.display = 'none';
		}
	}

	function updateScopeVisibility() {
		const scope = applyToSelect ? applyToSelect.value : 'all_products';
		const rowProducts = document.querySelector('.adrightly-row-products');
		const rowCategories = document.querySelector('.adrightly-row-categories');

		if (scope === 'specific_products') {
			if (rowProducts) rowProducts.style.display = '';
			if (rowCategories) rowCategories.style.display = 'none';
		} else if (scope === 'specific_categories') {
			if (rowProducts) rowProducts.style.display = 'none';
			if (rowCategories) rowCategories.style.display = '';
		} else {
			if (rowProducts) rowProducts.style.display = 'none';
			if (rowCategories) rowCategories.style.display = 'none';
		}
	}

	ruleTypeSelect.addEventListener('change', updateRuleTypeVisibility);
	if (applyToSelect) {
		applyToSelect.addEventListener('change', updateScopeVisibility);
	}

	updateRuleTypeVisibility();
	updateScopeVisibility();

	// Dynamic tier rows
	if (addTierBtn && tiersTableBody) {
		addTierBtn.addEventListener('click', function () {
			const index = tiersTableBody.querySelectorAll('tr').length;
			const tr = document.createElement('tr');
			const removeLabel = (window.adrightlyAdminData && window.adrightlyAdminData.removeText) ? window.adrightlyAdminData.removeText : 'Remove';

			tr.innerHTML = `
				<td><input type="number" min="1" name="adrightly_tiers[${index}][min]" value="" class="small-text" required /></td>
				<td><input type="number" min="1" name="adrightly_tiers[${index}][max]" value="" class="small-text" /></td>
				<td><input type="number" step="0.01" min="0" name="adrightly_tiers[${index}][value]" value="" class="regular-text" required /></td>
				<td><button type="button" class="button adrightly-remove-tier">${removeLabel}</button></td>
			`;
			tiersTableBody.appendChild(tr);
		});

		tiersTableBody.addEventListener('click', function (e) {
			if (e.target && e.target.classList.contains('adrightly-remove-tier')) {
				const row = e.target.closest('tr');
				if (row) {
					row.remove();
				}
			}
		});
	}
});
