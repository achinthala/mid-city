export default function(start, end, duration, func, easing = null) {
    let complete = false;
    let time = 0;
    let progress = 0;
    let value = start;

    const tick = () => {
        time += 10;

        if (complete) {
            progress = 1;
            value = end;
        } else {
            progress = time / duration;
            value = start + (end - start) * (easing ? easing(progress) : progress);
        }

        func(value, progress);
    }

    tick();
    
    const animate = setInterval(() => {
        if (complete) clearInterval(animate);
        tick();
    }, 10);

    // resolve promise after duration
    return new Promise((resolve, reject) => {
        setTimeout(() => {
            complete = true;
            resolve(complete);
        }, duration);
    })
}