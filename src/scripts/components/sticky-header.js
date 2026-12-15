export default function stickyHeader() {

    const headerEl = document.querySelector('.c-header');
    const stickyEl = headerEl?.querySelectorAll('.c-header__main, .c-header__banner');
    const html = document.querySelector('html');

    if (!headerEl && !stickyEl) return;

    let top = 0;
    stickyEl.forEach(el => {
        el.style.position = "sticky";
        el.style.top = top + 'px';
        top = top + el.clientHeight;
    })

    headerEl.style.position = "sticky";

    function _updatePosition() {
        // set header height property globally for other css values to reference
        const totalHeight = Array.from(stickyEl).reduce((total, el) => total + el.clientHeight, 0);
        html.style.setProperty('--mc-header-height', totalHeight + 'px' );

        // set offset on header to hide top element
        headerEl.style.top = (totalHeight - headerEl.clientHeight + 1) + 'px';
    }

    _updatePosition();


    window.addEventListener('resize', () => {
        _updatePosition();
    }, { passive: true })

}
