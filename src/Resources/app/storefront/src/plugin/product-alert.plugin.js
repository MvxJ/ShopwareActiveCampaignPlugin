import { emailField, responseView } from '../helper/product-alert';
import { loadFormState } from '../helper/form-state-loader';

/**
 * "Notify me" form (back in stock, price drop): the e-mail field is hidden for logged-in customers
 * (private form state), the submit goes through the storefront route (captcha first), errors at the
 * fields, the success message replaces the form.
 */
export default class MvxActiveCampaignProductAlertPlugin extends window.PluginBaseClass {
    static options = {
        submitUrl: '',
        stateUrl: '',
        messages: {},
    };

    init() {
        this.form = this.el.querySelector('form');
        if (!this.form) {
            return;
        }
        this.status = this.el.querySelector('.mvx-ac-product-alert__status');
        this.submitButton = this.el.querySelector('.mvx-ac-product-alert__submit');
        this.form.addEventListener('submit', (event) => this.onSubmit(event));
        loadFormState(this.options.stateUrl).then((state) => this.applyState(state));
    }

    applyState(state) {
        const { showEmail, email } = emailField(state);
        const wrapper = this.el.querySelector('[data-mvx-ac-alert-field="email"]');
        const input = wrapper && wrapper.querySelector('input');
        if (!wrapper || !input) {
            return;
        }
        wrapper.hidden = !showEmail;
        if (!showEmail) {
            input.value = email;
            input.required = false;
        }
    }

    onSubmit(event) {
        event.preventDefault();
        this.clearErrors();
        this.setBusy(true);

        fetch(this.options.submitUrl, {
            method: 'POST',
            body: new FormData(this.form),
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        })
            .then((response) => response.json().catch(() => null).then((body) => ({ status: response.status, body })))
            .then(({ status, body }) => this.show(responseView(status, body, this.options.messages.general)))
            .catch(() => this.show(responseView(0, null, this.options.messages.general)))
            .finally(() => this.setBusy(false));
    }

    show(view) {
        if (view.kind === 'success') {
            const success = document.createElement('div');
            success.className = 'alert alert-success mvx-ac-product-alert__success';
            success.setAttribute('role', 'status');
            success.setAttribute('tabindex', '-1');
            success.textContent = view.message;
            this.form.replaceWith(success);
            success.focus();

            return;
        }
        if (view.kind === 'captcha') {
            this.status.innerHTML = view.html;

            return;
        }
        if (view.kind === 'field') {
            const wrapper = this.el.querySelector(`[data-mvx-ac-alert-field="${view.field}"]`);
            const input = wrapper && wrapper.querySelector('input');
            const feedback = wrapper && wrapper.querySelector('.invalid-feedback');
            if (input && feedback) {
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
                feedback.textContent = view.message;
                feedback.classList.add('d-block');
                input.focus();

                return;
            }
        }
        const alert = document.createElement('div');
        alert.className = 'alert alert-danger';
        alert.textContent = view.message;
        this.status.replaceChildren(alert);
    }

    clearErrors() {
        this.status.replaceChildren();
        this.el.querySelectorAll('.is-invalid').forEach((input) => {
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
        });
        this.el.querySelectorAll('.invalid-feedback').forEach((feedback) => {
            feedback.textContent = '';
            feedback.classList.remove('d-block');
        });
    }

    setBusy(busy) {
        if (this.submitButton) {
            this.submitButton.disabled = busy;
        }
        this.form.setAttribute('aria-busy', busy ? 'true' : 'false');
    }
}
