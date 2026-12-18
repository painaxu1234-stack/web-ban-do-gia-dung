(() => {
    const button = document.querySelector('#voice-search');
    const input = document.querySelector('#search-input');
    const status = document.querySelector('#voice-search-status');
    if (!button || !input || !status) return;

    button.hidden = false;
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!Recognition || !window.isSecureContext) {
        button.addEventListener('click', () => {
            status.textContent = 'Tìm bằng giọng nói cần trình duyệt hỗ trợ và HTTPS hoặc localhost. Bạn vẫn có thể nhập từ khóa.';
        });
        return;
    }

    const recognition = new Recognition();
    recognition.lang = 'vi-VN';
    recognition.interimResults = false;
    let listening = false;
    recognition.onend = () => {
        listening = false;
        button.setAttribute('aria-pressed', 'false');
        if (status.textContent === 'Đang nghe…') status.textContent = 'Đã dừng nghe.';
    };
    recognition.onerror = ({error}) => {
        status.textContent = error === 'not-allowed' || error === 'service-not-allowed'
            ? 'Hãy cấp quyền micrô hoặc nhập từ khóa.'
            : 'Chưa nhận được giọng nói. Hãy thử lại hoặc nhập từ khóa.';
    };
    recognition.onresult = ({results}) => {
        const transcript = results[0][0].transcript.trim()
            .replace(/^(?:tìm kiếm|tìm cho tôi|tìm)\s+/iu, '')
            .replace(/[.!?…]+$/u, '').trim();
        if (!transcript) return;
        input.value = transcript;
        status.textContent = 'Đang tìm sản phẩm…';
        input.form.requestSubmit();
    };
    button.addEventListener('click', () => {
        if (listening) {
            recognition.stop();
            return;
        }
        try {
            recognition.start();
            listening = true;
            button.setAttribute('aria-pressed', 'true');
            status.textContent = 'Đang nghe…';
        } catch {
            status.textContent = 'Chưa thể mở micrô. Hãy thử lại hoặc nhập từ khóa.';
        }
    });
})();
