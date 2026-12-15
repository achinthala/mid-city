import throttle from 'helpers/throttle';

export default function () {
    const components = document.querySelectorAll("[data-sidebar-js]");

    components.forEach(el => {
        new Sidebar(el);
    });
}

class Sidebar {
    constructor(root) {
        if (!root) return;

        this.root = root;
        this.links = root.querySelectorAll("a.o-sidebar-button");
        this.anchors = [];
        this.anchorPositions = [];

        this.init();
    }

    init() {

        // find anchor elements
        this.anchors = Array.from(this.links).map(l => {
            const hash = l.href.split("#")[1];
            const anchor = document.querySelector(`#${hash}`);
            return anchor;
        });

        // find hash locations
        this.locateAnchors();

        // set initial anchor
        this.onScroll();

        // set resize listener
        window.addEventListener('resize', () => {
            this.onResize()
        }, { passive: true });

        // set scroll listener
        const scrollListener = throttle(() => {
            this.onScroll()
        }, 150);
        document.addEventListener('scroll', scrollListener, { passive: true });
    }

    onScroll() {
        let currentAnchorIndex = this.anchorPositions.reduce((index, next) => {
            return index + (next < (window.scrollY + 100) ? 1 : 0);
        }, -1);

        if (currentAnchorIndex < 0) {
            this.selectLink(this.links[0]);
            history.replaceState({}, '', location.href.replace(location.hash, ""));
        } else {
            this.selectLink(this.links[currentAnchorIndex]);

        }
    }

    onResize() {
        this.locateAnchors();
    }

    selectLink(link) {
        this.links.forEach(link => {
            link.classList.remove('active');
        });

        link.classList.add('active');
        history.replaceState({}, '', link.href);
    }

    locateAnchors() {
        this.anchorPositions = Array.from(this.anchors)
            .map(
                el => el.getBoundingClientRect().top + window.scrollY
            );
    }
}