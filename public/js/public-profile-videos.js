(() => {
    const section = document.querySelector('[data-public-videos]');
    if (!section) return;
    const dialog = section.querySelector('dialog');
    const player = dialog.querySelector('video');
    const title = dialog.querySelector('h3');
    const error = dialog.querySelector('.dv-video-error');
    let opener;
    let previousOverflow;

    section.querySelectorAll('[data-video-url]').forEach((card) => {
        card.addEventListener('click', () => {
            opener = card;
            previousOverflow = document.body.style.overflow;
            title.textContent = card.dataset.videoTitle;
            error.hidden = true;
            player.poster = card.dataset.videoPoster;
            player.src = card.dataset.videoUrl;
            dialog.showModal();
            document.body.style.overflow = 'hidden';
            player.play()?.catch(() => { /* Native controls remain available if autoplay is blocked. */ });
        });
    });
    dialog.querySelector('.dv-video-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) return;
        const bounds = dialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        player.pause();
        player.removeAttribute('src');
        player.removeAttribute('poster');
        player.load();
        error.hidden = true;
        document.body.style.overflow = previousOverflow ?? '';
        opener?.focus();
    });
    player.addEventListener('error', () => { if (dialog.open) error.hidden = false; });
})();
