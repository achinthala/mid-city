import http from '../core/http';
import {
    loadSessionToken,
    storeSessionToken,
    storeRefreshToken,
    deleteSessionToken,
    deleteRefreshToken,
    loadRefreshToken,
} from '../core/cookies';

export async function login({
    username,
    password,
    remember = false,
} = {}) {
    const json = {
        username: username,
        password: password,
    };

    try {

        const { data } = await http.post('Sessions', json);

        if (data?.sessionToken) {

            storeSessionToken(data.sessionToken, remember);

            if (remember) {
                storeRefreshToken(data.refreshToken ?? '');
            }
            
            return data;
        }

    } catch ({response}) {
        throw response?.data?.errors ?? [];
    }

}

export async function logout() {
    deleteSessionToken();
    deleteRefreshToken();
}

export function getLoggedInState() {
    const token = loadSessionToken();
    const refreshToken = loadRefreshToken();

    return token != null || refreshToken != null;
}

export function storeAuth(data, remember = false) {
    storeSessionToken(data.sessionToken, remember);
    storeRefreshToken(data.refreshToken ?? '');
}