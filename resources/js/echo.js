import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// Start only after Baytak login. Do not put the token in a URL or event payload.
export function connectChat(accessToken, userId, onUpdate, onConnection = () => {}) {
    const echo = new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST || '127.0.0.1',
        wsPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
        forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                axios.post('/api/v1/broadcasting/auth', {
                    socket_id: socketId,
                    channel_name: channel.name,
                }, {
                    headers: {
                        Accept: 'application/json',
                        Authorization: `Bearer ${accessToken}`,
                    },
                }).then(({ data }) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        }),
    });

    echo.connector.pusher.connection.bind('state_change', ({ current }) => {
        if (current !== 'connected') onConnection(current);
        // A connected socket is not yet an authorized private subscription.
    });
    echo.private(`inbox.${userId}`)
        .subscribed(() => {
            onConnection('subscribed');
            onUpdate(null);
        })
        .error(() => onConnection('subscription_error'))
        .listen('.conversation.updated', ({ conversation_id }) => onUpdate(conversation_id));

    return echo; // Disconnect on logout with echo.disconnect().
}
