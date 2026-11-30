import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['street', 'postalCode', 'city', 'country', 'results', 'status'];
    static values = { url: String };

    disconnect() {
        this.clear();
    }

    search() {
        this.clear();
        const street = this.streetTarget.value.trim();
        if (this.countryTarget.value !== 'FR' || street.length < 4) return;

        const query = [street, this.postalCodeTarget.value.trim(), this.cityTarget.value.trim()].filter(Boolean).join(' ');
        this.timer = setTimeout(() => this.load(query), 300);
    }

    escape(event) {
        if (!this.resultsTarget.hidden) {
            event.stopPropagation();
            this.clear();
            this.streetTarget.focus();
        }
    }

    clear() {
        clearTimeout(this.timer);
        this.request?.abort();
        if (this.hasResultsTarget) {
            this.resultsTarget.replaceChildren();
            this.resultsTarget.hidden = true;
        }
        if (this.hasStatusTarget) this.statusTarget.textContent = '';
    }

    async load(query) {
        const request = new AbortController();
        this.request = request;
        try {
            const url = new URL(this.urlValue, window.location.href);
            url.searchParams.set('q', query);
            const response = await fetch(url, { signal: request.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Suggestions unavailable');
            const suggestions = await response.json();
            if (request.signal.aborted) return;

            for (const suggestion of suggestions) {
                const row = document.createElement('li');
                row.className = 'list-group-item p-0';
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-ghost-primary w-100 text-start text-wrap justify-content-start';
                button.textContent = suggestion.label;
                button.addEventListener('click', () => this.choose(suggestion));
                row.append(button);
                this.resultsTarget.append(row);
            }
            this.resultsTarget.hidden = suggestions.length === 0;
            this.statusTarget.textContent = suggestions.length
                ? 'Suggestions disponibles. Utilisez Tab pour les parcourir.'
                : 'Aucune suggestion. Vous pouvez saisir l’adresse à la main.';
        } catch (error) {
            if (!request.signal.aborted) this.statusTarget.textContent = 'Suggestions indisponibles. Vous pouvez saisir l’adresse à la main.';
        }
    }

    choose(suggestion) {
        this.streetTarget.value = suggestion.street;
        this.postalCodeTarget.value = suggestion.postalCode;
        this.cityTarget.value = suggestion.city;
        this.clear();
        this.streetTarget.focus();
    }
}
