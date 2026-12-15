export default function(
    open,
    settings = {}
) {
    const {container, inner, augment, onTransitionEnd} = settings;
    if (!container || !inner) throw "Container and Inner elements are required";

    // set height vars
    const contentHeight = inner.clientHeight;
    const startHeight = container.clientHeight;
    // set initial height
    container.style.height = startHeight + 'px';
    container.style.transition = "unset";

    if (augment) {
        augment();
    }

    setTimeout(() => {
        const newHeight = open ? contentHeight : 0;

        container.style.height = newHeight + "px";
        container.style.removeProperty("transition");

        container.addEventListener('transitionend', () => {
            container.style.removeProperty("height");

            if (onTransitionEnd) {
                onTransitionEnd();
            }
        }, {once: true});
    }, 10);
}