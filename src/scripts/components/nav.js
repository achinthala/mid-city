import animateHeight from 'helpers/heightAnimator';
import debounce from 'helpers/debounce';

export default function initNav() {
    const root = document.querySelector("#main-nav");
    if (!root) return;

    new Menu(root);
}


class Menu {
    constructor(root) {
        if (!root) return;

        this.root = root;

        this.navId = root.id;
        this.startActive = this.root.dataset.initialState == 'active';
        this._isActive = this.startActive;
        this._currentLink = null;

        this.setInnerElements();
        this.init();
    }

    init() {
        this.applyActiveClasses();
        this.setEventListeners();
    }

    setInnerElements() {
        // get all direct children that are links
        this.links = Array.from(this.root.children).filter(
            c => c.classList.contains('c-nav__link')
        );

        // set menu
        this.menu = document.querySelector(`[data-nav="${this.navId}"]`);

        // set menu inner container
        this.menuContainer = this.menu.firstElementChild;
        this.menuContent = this.menuContainer.firstElementChild;
    }

    setEventListeners() {
        this.links.forEach(link => {
            link.addEventListener('click', () => {
                if (this.currentLink == link && this.isActive) {
                    this.isActive = false;
                } else {
                    this.isActive = true;
                    if (this.currentLink) this.currentLink.classList.remove('active');
                    this.currentLink = link;
                    this.currentLink.classList.add('active');
                    this.setMenuContent();
                    this.setMenuPosition();
                }
            });

        });

        // click outside
        window.addEventListener('click', (e) => {

            if (!this.isActive) return;
            if (this.root.contains(e.target) || this.menu.contains(e.target)) return;

            this.isActive = false;
        });

    }


    get isActive() {
        return this._isActive;
    }

    set isActive(state) {

        //GUARD - exit if no changes are necessary
        if (this._isActive == state) return;

        //true = open, false = closed
        if (typeof state !== 'boolean') {
            throw 'active state must be of type "Boolean"'
        }

        //set new active state
        this._isActive = state;


        if (!state) {
            if (this.currentLink) this.currentLink.classList.remove('active');
            this.currentLink = null;
        }

        //--- dropdown height animation ---//
        animateHeight(state, {
            container: this.menuContainer,
            inner: this.menuContent,
            augment: () => {
                this.applyActiveClasses();
            },
        });
    }

    get currentLink() {
        return this._currentLink;
    }

    set currentLink(link) {
        this._currentLink = link;
    }

    applyActiveClasses(_state = null) {
        const state = _state ?? this.isActive;

        // apply active class to menu
        if (state) {
            this.menu.classList.add('active');
        } else {
            this.menu.classList.remove('active');
        }

        // apply aria expanded to menu
        this.menu.ariaExpanded = state ? "true" : "false";
    }

    setMenuContent(link = this.currentLink) {
        const content = this.menu.querySelectorAll(`[data-index]`);
        content.forEach(el => {
            if (el.dataset.index === link.dataset.menuIndex) {
                el.classList.add('active');
            } else {
                el.classList.remove('active');
            }
        })
    }

    setMenuPosition(el = this.currentLink) {
        const pos = el.getBoundingClientRect().left;
        const menuPos = Math.max(0, pos - 50);

        const menuWidth = this.menu.offsetWidth;

        if (menuPos + menuWidth < window.innerWidth) {
            this.menu.style.left = `${menuPos}px`;
        } else {
            this.menu.style.left = `${Math.max( window.innerWidth - menuWidth, 0)}px`;
        }
    }
}