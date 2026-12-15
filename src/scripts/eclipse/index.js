import { getProductQuantity, getProductPriceAndQty } from './lib/methods/products';
import { login, getLoggedInState, logout, storeAuth} from './lib/methods/auth';

// ===================== Eclipse API Methods ==================== //
export {
    getProductQuantity,
    getProductPriceAndQty,
    login,
    logout,
    getLoggedInState,
    storeAuth,
};