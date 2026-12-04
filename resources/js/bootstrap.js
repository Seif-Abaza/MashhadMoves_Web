window._ = require('lodash');

try {
    require('bootstrap');
} catch (e) {}

/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

window.axios = require('axios');

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

import Echo from 'laravel-echo';

window.Pusher = require('pusher-js');

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY ?? process.env.MIX_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST ?? process.env.MIX_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? process.env.MIX_REVERB_PORT,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? process.env.MIX_REVERB_PORT,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? process.env.MIX_REVERB_SCHEME) === 'https',
    enabledTransports: ['ws', 'wss'],
});
