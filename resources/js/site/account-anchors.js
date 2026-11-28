const MOVED = {
    '#sharing': '/account/privacy#sharing',
    '#keys': '/account/api-keys',
    '#uploads': '/account/storage#uploads',
    '#delete': '/account/storage#delete',
};

const moved = window.location.pathname === '/account' ? MOVED[window.location.hash] : undefined;
if (moved !== undefined) window.location.replace(moved);
