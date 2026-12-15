// Throttle receives an input function, and waits to evaluate it until there is a sufficient delay since the last trigger

export default function throttle(func, delay=250) {
    let waiting = false;
	let obj = this;
    return (...args) => {
        if (waiting) return;

        waiting = true;
        func.apply(obj, args);

        setTimeout(() => {
            waiting = false;
        }, delay);
    };
}