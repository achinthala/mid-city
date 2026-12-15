let locked = false;
let scrollY = 0;

function isInsideScrollable(target) {
    let node = target;
    while (node && node !== document.body && node !== document.documentElement) {
        if (node instanceof HTMLElement) {
            const style = window.getComputedStyle(node);
            const overflowY = style.overflowY;
            if (
                (overflowY === 'auto' || overflowY === 'scroll') &&
                node.scrollHeight > node.clientHeight + 1
            ) {
                return true;
            }
        }
        node = node.parentNode;
    }
    return false;
}

function onTouchMove(event) {
    if (!isInsideScrollable(event.target)) {
        event.preventDefault();
    }
}

export function lockBodyScroll() {
    if (locked) {
        return;
    }
    locked = true;
    scrollY = window.scrollY || window.pageYOffset || 0;
    document.documentElement.classList.add('is-filters-sheet-open');
    document.body.classList.add('is-filters-sheet-open');
    document.body.style.position = 'fixed';
    document.body.style.top = `-${scrollY}px`;
    document.body.style.left = '0';
    document.body.style.right = '0';
    document.body.style.width = '100%';
    document.addEventListener('touchmove', onTouchMove, { passive: false });
}

export function unlockBodyScroll() {
    if (!locked) {
        return;
    }
    locked = false;
    document.documentElement.classList.remove('is-filters-sheet-open');
    document.body.classList.remove('is-filters-sheet-open');
    document.body.style.position = '';
    document.body.style.top = '';
    document.body.style.left = '';
    document.body.style.right = '';
    document.body.style.width = '';
    document.removeEventListener('touchmove', onTouchMove);
    window.scrollTo(0, scrollY);
}
