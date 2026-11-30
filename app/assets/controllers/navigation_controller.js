import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['menu', 'toggle'];

    connect() {
        this.close();
    }

    toggle() {
        this.isOpen ? this.close() : this.open();
    }

    get isOpen() {
        return this.menuTarget.classList.contains('is-open');
    }

    open() {
        this.menuTarget.classList.add('is-open');
        this.toggleTarget.setAttribute('aria-expanded', 'true');
        this.toggleTarget.setAttribute('aria-label', 'Fermer le menu');
    }

    close() {
        this.menuTarget.classList.remove('is-open');
        this.toggleTarget.setAttribute('aria-expanded', 'false');
        this.toggleTarget.setAttribute('aria-label', 'Ouvrir le menu');
    }

    escape() {
        if (this.isOpen) {
            this.close();
            this.toggleTarget.focus();
        }
    }

    dismiss(event) {
        if (this.isOpen && !this.element.contains(event.target)) {
            this.close();
        }
    }

    followLink(event) {
        if (this.isOpen && event.target.closest('a')) {
            this.close();
        }
    }
}
