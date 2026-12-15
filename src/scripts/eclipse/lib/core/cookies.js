// ============================================================== //
// ============== Manage session tokens in cookies ============== //
// ============================================================== //


// Dynamic function to create two methods (getter, setter) to retrieve
// and update a cookie with a given name
function cookieMethods(cookieName) {
    const getter = () => {
        const value = `; ${cookieName}=`;
        const cookie = `; ${document.cookie}`;
        const parts = cookie.split(value);
        if (parts.length === 2) return parts[1].split(';')[0];
    };

    const setter = (value, expires = null) => {
        let expiresString = '';
        if (expires) {
            // take expires as integer expressing duration from now, and create expiration string
            const now = new Date();
            const expireDate = now;
            expireDate.setTime(now.getTime() + expires);
            expiresString = expireDate.toUTCString();
        }

        document.cookie = `${cookieName}=${value};path=/${expires ? `;expires=${expiresString}` : ""}`;
    }

    const deleter = () => {
        document.cookie = `${cookieName}=;path=/;expires=Thu, 01 Jan 1970 00:00:01 GMT"`;
    }

    return [getter, setter, deleter];
}


// ============================================================== //
// ======================= Session Token ======================== //
// ============================================================== //

const [loadSessionToken, saveSessionTokenCookie, deleteSessionToken] = cookieMethods('eclipseSessionToken');
// store session token with optional expiration time of 4 hours
const storeSessionToken = (token, remember) => {
    // const expires = remember ? 1000 * 60 * 60 * 4 : null;
    // saveSessionTokenCookie(token, expires);
    saveSessionTokenCookie(token);
}
export { loadSessionToken, storeSessionToken, deleteSessionToken };



// ============================================================== //
// ======================= Refresh Token ======================== //
// ============================================================== //

const [loadRefreshToken, saveRefreshTokenCookie, deleteRefreshToken] = cookieMethods('eclipseRefreshToken');
// store refresh token with standard expiration time of 2 weeks
const storeRefreshToken = (token) => {
    saveRefreshTokenCookie(token, 1000 * 60 * 60 * 24 * 14);
}
export { loadRefreshToken, storeRefreshToken, deleteRefreshToken };



// ============================================================== //
// ====================== Refreshing State ====================== //
// ============================================================== //

const [getRefreshState, setRefreshState] = cookieMethods('refreshState');
const isRefreshing = () => {
    const state = getRefreshState();
    return state == "refreshing";
};
const setRefreshing = (state = true) => {
    setRefreshState(state ? "refreshing" : "", 1000 * 60);
};
export { isRefreshing, setRefreshing };


// ============================================================== //
// ============================================================== //

