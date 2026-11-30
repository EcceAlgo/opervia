import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['customer', 'address', 'create', 'status'];
    static values = { listUrl: String, newUrl: String };

    connect() {
        const hasCustomer = this.customerTarget.value !== '';
        this.addressTarget.disabled = !hasCustomer || this.addressTarget.options.length <= 1;
        if (hasCustomer && this.addressTarget.disabled) {
            this.statusTarget.textContent = 'Ce client n’a aucune adresse active.';
        }
    }

    disconnect() {
        this.request?.abort();
    }

    change() {
        this.pendingAddress = false;
        this.load();
    }

    creating() {
        this.pendingAddress = true;
    }

    refreshAfterCreate() {
        if (this.pendingAddress) this.load(this.addressTarget.value, true);
    }

    async load(selected = '', keepChoicesOnError = false) {
        this.request?.abort();
        const customer = this.customerTarget.value;
        const address = this.addressTarget;
        this.createTarget.hidden = !customer;
        this.statusTarget.textContent = '';

        if (!keepChoicesOnError) {
            address.replaceChildren(new Option(customer ? 'Sélectionner une adresse' : 'Sélectionner d’abord un client', ''));
            address.disabled = true;
        }
        if (!customer) return;

        this.createTarget.href = this.urlFor(this.newUrlValue, customer);
        if (!keepChoicesOnError) this.statusTarget.textContent = 'Chargement des adresses…';
        const request = new AbortController();
        this.request = request;
        try {
            const response = await fetch(this.urlFor(this.listUrlValue, customer), {
                signal: request.signal,
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('Address list unavailable');
            const choices = await response.json();
            if (request.signal.aborted) return;

            address.replaceChildren(new Option('Sélectionner une adresse', ''));
            for (const { id, label } of choices) {
                address.add(new Option(label, id, false, String(id) === selected));
            }
            address.disabled = choices.length === 0;
            this.statusTarget.textContent = choices.length === 0 ? 'Ce client n’a aucune adresse active.' : '';
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.statusTarget.textContent = 'Les adresses n’ont pas pu être chargées. Resélectionnez le client pour réessayer.';
            }
        }
    }

    urlFor(template, customer) {
        return template.replace(/\/0(?=\/)/, '/' + encodeURIComponent(customer));
    }
}
