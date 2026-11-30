import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['option'];

    connect() {
        this.storageKey = 'opervia-theme';
        this.mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

        this.preference = this.getPreference();

        this.handleSystemChange = () => {
            if (this.preference === 'system') {
                this.applyTheme();
            }
        };

        this.mediaQuery.addEventListener('change', this.handleSystemChange);

        this.applyTheme();
    }

    disconnect() {
        this.mediaQuery.removeEventListener('change', this.handleSystemChange);
    }

    light() {
        this.setPreference('light');
    }

    dark() {
        this.setPreference('dark');
    }

    system() {
        this.setPreference('system');
    }

    getPreference() {
        let preference = document.documentElement.dataset.themePreference;

        try {
            preference = localStorage.getItem(this.storageKey) || preference;
        } catch {
            // Storage unavailable
        }

        return ['light', 'dark', 'system'].includes(preference)
            ? preference
            : 'system';
    }

    setPreference(preference) {
        this.preference = preference;

        try {
            localStorage.setItem(this.storageKey, preference);
        } catch {
            // Storage unavailable
        }

        this.applyTheme();
    }

    applyTheme() {
        const theme = this.preference === 'system'
            ? (this.mediaQuery.matches ? 'dark' : 'light')
            : this.preference;

        const root = document.documentElement;

        root.dataset.bsTheme = theme;
        root.dataset.themePreference = this.preference;
        root.style.colorScheme = theme;

        this.updateOptions();
    }

    updateOptions() {
        this.optionTargets.forEach((option) => {
            const active = option.dataset.theme === this.preference;
            option.setAttribute('aria-pressed', String(active));
        });
    }
}
