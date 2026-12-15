// Debounce receives an input function, and waits to evaluate it until there is a sufficient delay inbetween triggering

export default function debounce(func, delay=1000) {
    let timeoutId;
	let obj = this;
    return (...args) => {
        clearTimeout(timeoutId);
        timeoutId = setTimeout(() => {
            timeoutId = null;
            func.apply(obj, args);
        }, delay);
    };
}