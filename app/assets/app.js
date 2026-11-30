import './stimulus_bootstrap.js';

import '@fontsource-variable/plus-jakarta-sans/index.min.css';
import '@tabler/core/dist/css/tabler.min.css';
import '@tabler/core';

import './styles/app.css';
import './styles/themes.css';
import './styles/landing.css';
import './styles/auth.css';
import './styles/work.css';

import {
    createIcons, ArrowLeft, ArrowRight, CalendarDays, Check, CircleAlert,
    ClipboardCheck, Eye, EyeOff, Layers, LayoutDashboard, LockKeyhole,
    LogIn, LogOut, Mail, MapPin, Menu, Monitor, Moon, Sun, UsersRound, X
} from 'lucide';

const renderIcons = () => {
    createIcons({
        icons: {
            ArrowLeft, ArrowRight, CalendarDays, Check, CircleAlert, ClipboardCheck, Eye,
            EyeOff, Layers, LayoutDashboard, LockKeyhole, LogIn, LogOut, Mail, MapPin,
            Menu, Monitor, Moon, Sun, UsersRound, X
        }
    });
};

document.addEventListener('turbo:load', renderIcons);
renderIcons();
