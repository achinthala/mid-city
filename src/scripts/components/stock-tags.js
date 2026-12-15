export default function() {
    console.log('stock tags loaded');

    document.addEventListener('touchstart', (e) => {
        let availabilityDropdown = e.target.closest('.o-tag')?.querySelector('.c-branch-availability');
        if (!availabilityDropdown) return;
        if (availabilityDropdown.classList.contains('active')) return;

        // set to active, and remove on next touch event. Touch outside should close, and clicking on tag again should close.
        availabilityDropdown.classList.add('active');
        let closeEvent = (e) => {
            if (availabilityDropdown.contains(e.target)) return;
            availabilityDropdown.classList.remove('active');
            document.removeEventListener('touchstart', closeEvent);
        }
        document.addEventListener('touchstart', closeEvent);
    });

}