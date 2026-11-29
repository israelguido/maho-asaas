(() => {
    'use strict';
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-asaas-tokenize]');
        if (!button) return;
        const root = button.closest('[data-asaas-card-url]');
        const error = root.querySelector('[data-asaas-error]');
        const confirmation = root.querySelector('[data-asaas-confirmation]');
        const fields = root.querySelector('[data-asaas-fields]');
        const data = new FormData();
        data.append('form_key', root.dataset.asaasFormKey);
        fields.querySelectorAll('[data-asaas-field]').forEach(field => data.append(field.dataset.asaasField, field.value));
        confirmation.value = '';
        error.hidden = true;
        let rateLimited = false;
        button.disabled = true;
        try {
            const response = await fetch(root.dataset.asaasCardUrl, {method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store'});
            rateLimited = response.status === 429;
            const result = await response.json();
            if (!response.ok || !result.success || !/^[a-f0-9]{64}$/.test(result.confirmation)) throw new Error('tokenization failed');
            confirmation.value = result.confirmation;
            fields.querySelectorAll('[data-asaas-field]').forEach(field => { field.value = ''; });
            fields.hidden = true;
            root.querySelector('[data-asaas-confirmed]').hidden = false;
        } catch (_) {
            fields.querySelectorAll('[data-asaas-field="number"], [data-asaas-field="ccv"]').forEach(field => { field.value = ''; });
            error.textContent = rateLimited ? 'Muitas tentativas. Aguarde até uma hora antes de tentar novamente.' : 'Não foi possível confirmar o cartão. Confira os dados e o endereço de cobrança.';
            error.hidden = false;
        } finally {
            button.disabled = false;
        }
    });
})();
