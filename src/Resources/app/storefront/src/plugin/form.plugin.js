import { groupErrors, isVisible, prefillValues } from '../helper/form-state';
import { loadFormState } from '../helper/form-state-loader';

/**
 * Native ActiveCampaign form: visibility and prefill from the private state, submit through the
 * storefront route (captcha first), errors at the fields, success message in place of the form.
 */
export default class MvxActiveCampaignFormPlugin extends window.PluginBaseClass {
    static options = {
        submitUrl: '',
        stateUrl: '',
        visibility: 'all',
        listId: null,
        messages: {},
    };

    init() {
        this.form = this.el.querySelector('form');
        this.status = this.el.querySelector('.mvx-ac-form__status');
        this.submitButton = this.el.querySelector('.mvx-ac-form__submit');
        if (!this.form) {
            return;
        }

        this.form.addEventListener('submit', (event) => this.onSubmit(event));
        loadFormState(this.options.stateUrl).then((state) => this.applyState(state));
    }

    applyState(state) {
        this.el.hidden = !isVisible(this.options.visibility, state, this.options.listId);
        const values = prefillValues(state);
        Object.keys(values).forEach((target) => {
            const input = this.form.querySelector(`[name="fields[${target}]"]`);
            if (input && input.value === '') {
                input.value = values[target];
            }
        });
    }

    targets() {
        return Array.from(this.el.querySelectorAll('[data-mvx-ac-field]')).map((element) => element.getAttribute('data-mvx-ac-field'));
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
            .then(({ status, body }) => this.onResponse(status, body))
            .catch(() => this.showFormErrors([this.options.messages.general]))
            .finally(() => {
                this.setBusy(false);
                this.refreshCaptcha();
            });
    }

    onResponse(status, body) {
        // a failed captcha answers with Shopware's alert list
        if (Array.isArray(body)) {
            this.status.innerHTML = body.map((item) => item.alert || '').join('');
            this.focusFirstError();

            return;
        }
        if (status === 200 && body && body.message) {
            this.showSuccess(body.message);

            return;
        }
        if (status === 400 && body && Array.isArray(body.errors)) {
            const errors = groupErrors(body.errors, this.targets());
            Object.keys(errors.fields).forEach((target) => this.showFieldError(target, errors.fields[target]));
            if (errors.form.length > 0) {
                this.showFormErrors(errors.form);
            }
            this.focusFirstError();

            return;
        }
        this.showFormErrors([(body && body.message) || this.options.messages.general]);
    }

    showSuccess(message) {
        const success = document.createElement('div');
        success.className = 'alert alert-success mvx-ac-form__success';
        success.setAttribute('role', 'status');
        success.setAttribute('tabindex', '-1');
        success.textContent = message;
        this.form.replaceWith(success);
        success.focus();
    }

    showFieldError(target, message) {
        const wrapper = this.el.querySelector(`[data-mvx-ac-field="${CSS.escape(target)}"]`);
        if (!wrapper) {
            return;
        }
        wrapper.querySelectorAll('input, select, textarea').forEach((input) => {
            input.classList.add('is-invalid');
            input.setAttribute('aria-invalid', 'true');
        });
        const feedback = wrapper.querySelector('.invalid-feedback');
        if (feedback) {
            feedback.textContent = message;
            feedback.classList.add('d-block');
        }
    }

    showFormErrors(messages) {
        const alert = document.createElement('div');
        alert.className = 'alert alert-danger';
        alert.textContent = messages.filter(Boolean).join(' ');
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

    focusFirstError() {
        const invalid = this.el.querySelector('.is-invalid');
        if (invalid) {
            invalid.focus();
        }
    }

    setBusy(busy) {
        if (this.submitButton) {
            this.submitButton.disabled = busy;
        }
        this.form.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    refreshCaptcha() {
        const refresh = this.form.querySelector('.basic-captcha-content-refresh-icon');
        if (refresh) {
            refresh.click();
        }
    }
}
