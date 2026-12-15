import axios from "axios";
import {
    loadSessionToken,
    storeSessionToken,
    deleteSessionToken,
    loadRefreshToken,
    storeRefreshToken,
    deleteRefreshToken,
    isRefreshing,
    setRefreshing
} from "./cookies";


// Create an Axios instance using the eclipse base URL
const baseURL = 'https://igate.mid-city.com:5000/';
const http = axios.create({
    baseURL,
});


// ======= On every request, load the session token from local cookies ======= //
http.interceptors.request.use(config => {
    let token = loadSessionToken();

    config.headers = {
        ...config.headers,
        sessionToken: token,
    };

    return config;
});

// =================================================================== //
// =========== Run the following script on every response: =========== //
// =================================================================== //
// 
//  If unauthorized error:
//      - refresh the current session, using refresh token in cookies
//      - apply the new session token to the original request headers
//      - return a new promise by by calling a new axios request with
//        updated headers
// 
// =================================================================== //

http.interceptors.response.use(res => {
    return res;
}, async (err) => {
    const status = err.response?.status;

    let expired = false;
    try {
        expired = err.response?.data?.toLowerCase().includes('expired');
    } catch { }

    if ([401, 419].includes(status) || expired) {

        // If the error is from an expired session, try to refresh teh session
        const cb = () => {
            // Create a new axios request using the config from the previous request (found in the error obj)
            const newToken = loadSessionToken();

            return axios.request({
                ...err.config,
                headers: {
                    ...err.config.headers,
                    sessionToken: newToken,
                }
            });
        }

        if (isRefreshing()) {

            // The session is already being refreshed. Return a new promise that checks for when refreshing has completed, then resolves cb() which calls the previous request again.
            return new Promise(function (resolve, reject) {
                let timeout = setInterval(() => {
                    if (!isRefreshing()) {
                        clearInterval(timeout);
                        resolve(cb());
                    }
                }, 250);
            });

        } else {

            // The session has not begun refreshing, Refresh the session now
            const refreshed = await refreshSession();
            if (!refreshed) return Promise.reject();

            return Promise.resolve(cb());
        }

    }

    return Promise.reject(err);

});



// =================================================================== //
// ======= Refresh the session and store new tokens in cookies ======= //
// =================================================================== //

async function refreshSession(token = null) {

    const refreshToken = token ?? loadRefreshToken();
    if (!refreshToken) return false; // no refresh token available

    // set refreshing state
    setRefreshing();

    const json = {
        refreshToken: refreshToken
    };

    let newToken = false; //variable for storing new token, if successful
    try {

        const { data } = await axios.post(baseURL + 'SessionRefresh', json);

        if (data?.sessionToken) {
            newToken = data.sessionToken;
            storeSessionToken(newToken);

            if (data.refreshToken) {
                storeRefreshToken(data.refreshToken);
            }
        }

    } catch (err) {
        console.error(err);
        
        // Could not refresh session. Remove tokens.
        deleteSessionToken();
        deleteRefreshToken();

    } finally {
        setRefreshing(false);
        return newToken;
    }

}

export default http;