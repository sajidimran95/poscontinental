/**
 * Capture browser geolocation then call a Livewire clock method.
 * Falls back to null coords if permission denied / unavailable.
 */
window.posAttendanceGeo = function posAttendanceGeo(wire, method) {
    const call = (lat, lng) => {
        if (typeof wire[method] === 'function') {
            wire[method](lat, lng);
        }
    };

    if (!navigator.geolocation) {
        call(null, null);
        return;
    }

    navigator.geolocation.getCurrentPosition(
        (pos) => call(pos.coords.latitude, pos.coords.longitude),
        () => call(null, null),
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
};
