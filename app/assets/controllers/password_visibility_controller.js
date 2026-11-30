import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'toggle', 'showIcon', 'hideIcon'];

    connect() {
        this.hide();
        this.toggleTarget.hidden = false;
    }

    toggle() {
        this.setVisible(this.inputTarget.type === 'password');
    }

    hide() {
        this.setVisible(false);
    }

    setVisible(visible) {
        this.inputTarget.type = visible ? 'text' : 'password';
        this.toggleTarget.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        this.showIconTarget.hidden = visible;
        this.hideIconTarget.hidden = !visible;
    }
}
