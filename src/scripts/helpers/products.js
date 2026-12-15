export function qtyConstraintMessage(increment) {
    if (!increment || increment <= 1) return "";
    return `**Only available in increments of ${increment}**`;
}


/**
 * Check if a product is restricted
 * @param   Object  product             contains property "permission_tags"
 * @param   Array   userPermissionTags
 * @return  Bool
 * 
 */
export function productIsRestricted(product, userPermissionTags) {
    return !!getProductRestrictionMessage(product, userPermissionTags);
}

/**
 * Check if a product is restricted
 * @param   Object  product             contains property "permission_tags"
 * @param   Array   userPermissionTags  contains property "restrictedMessage"
 * @return  Bool|String
 * 
 */
export function getProductRestrictionMessage(product, userPermissionTags = []) {
             
    // whether to allow access to add to cart
    const userTags = userPermissionTags.reduce((obj, tag) => {
        obj[tag] = true;
        return obj;
    }, {});

    // check each product tag
    for (const tag of product.permission_tags) {
        if (!userTags[tag.id]) return tag.restrictedMessage;
    }

    return false;
}


/**
 * Check whether a user has access to a product
 * @param Object user 
 * @return Bool
 */
export function userHasProductRestrictions(user) {
    if (!user) return false;
    return (user.product_access == 'restricted' && !!user.product_restrictions);

}

/**
 * Check whether a user has access to a product
 * @param Object user 
 * @param Object product
 * @return Bool
 */
export function userCanAccessProduct(user, product) {
    if (!userHasProductRestrictions(user)) return true;

    if (user.product_restrictions.restrictive) {
        // contains list of ids NOT allowed
        return (!product.buy_line || !user.product_restrictions.ids?.includes(product.buy_line));
    } else {
        // contains an allow-list - product buy_line HAS to be in list
        return (!!product.buy_line && user.product_restrictions.ids?.includes(product.buy_line));
    }

}