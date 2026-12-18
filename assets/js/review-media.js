(() => {
    'use strict';
    const form = document.getElementById('reviewForm');
    if (!form) return;
    const submit = form.querySelector('button[type="submit"]');
    const csrf = form.querySelector('[name="csrf"]').value;
    let pending = 0;
    const notify = message => {
        if (window.Swal) window.Swal.fire('Chưa thể tải tệp', message, 'warning');
        else window.alert(message);
    };
    form.addEventListener('submit', event => {
        if (pending) {
            event.preventDefault();
            notify('Vui lòng đợi ảnh và video tải xong trước khi gửi đánh giá.');
        }
    });
    document.querySelectorAll('.media-upload-zone').forEach(zone => {
        const pid = zone.dataset.pid;
        const input = zone.querySelector('input[type="file"]');
        const preview = document.getElementById('preview_' + pid);
        const hidden = document.getElementById('media_' + pid);
        const status = document.createElement('p');
        status.className = 'small text-muted mt-2';
        status.setAttribute('role', 'status');
        preview.after(status);
        let list;
        try { list = JSON.parse(hidden.value || '[]'); } catch { list = []; }
        if (!Array.isArray(list)) list = [];
        let queue = Promise.resolve();
        const render = () => {
            preview.replaceChildren();
            list.forEach((item, index) => {
                const container = document.createElement('div');
                container.className = 'media-item';
                const media = document.createElement(item.type === 'video' ? 'video' : 'img');
                media.src = '../' + item.path;
                if (item.type === 'video') media.controls = true;
                else media.alt = 'Ảnh đánh giá sản phẩm';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'media-remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', item.type === 'video' ? 'Xóa video đính kèm' : 'Xóa ảnh đính kèm');
                remove.addEventListener('click', () => {
                    list.splice(index, 1);
                    hidden.value = JSON.stringify(list);
                    render();
                });
                container.append(media, remove);
                preview.append(container);
            });
        };
        const upload = async file => {
            const type = file.type.startsWith('video/') ? 'video' : file.type.startsWith('image/') ? 'image' : '';
            if (!type) { notify('Chỉ chọn ảnh hoặc video được hỗ trợ.'); return; }
            if (type === 'video' && list.some(item => item.type === 'video')) {
                notify('Mỗi đánh giá chỉ được đính kèm một video.'); return;
            }
            if (type === 'image' && list.filter(item => item.type === 'image').length >= 5) {
                notify('Mỗi đánh giá chỉ được đính kèm tối đa năm ảnh.'); return;
            }
            const body = new FormData();
            body.append('file', file);
            body.append('csrf', csrf);
            try {
                const response = await fetch('../ajax/upload_review_media.php', {method: 'POST', body});
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Vui lòng thử lại sau.');
                // Only accept the generated relative path returned by the shop.
                if (result.type !== type || typeof result.path !== 'string' ||
                    !/^assets\/uploads\/review\/review_\d+_\d+_[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp|mp4|mov|webm)$/.test(result.path)) {
                    throw new Error('Phản hồi tệp không hợp lệ. Vui lòng thử lại.');
                }
                list.push({type, path: result.path});
                hidden.value = JSON.stringify(list);
                render();
            } catch (error) { notify(error.message || 'Không kết nối được. Vui lòng thử lại.'); }
        };
        const enqueue = files => {
            const selected = Array.from(files || []);
            if (!selected.length) return;
            pending++;
            if (submit) submit.disabled = true;
            status.textContent = 'Đang tải tệp đính kèm…';
            // Serialize a batch so five simultaneous uploads cannot bypass its limit.
            queue = queue.then(async () => { for (const file of selected) await upload(file); })
                .finally(() => {
                    pending--;
                    if (submit) submit.disabled = pending > 0;
                    status.textContent = 'Đã đính kèm ' + list.filter(item => item.type === 'image').length +
                        ' ảnh và ' + list.filter(item => item.type === 'video').length + ' video.';
                });
        };
        zone.addEventListener('click', event => { if (event.target !== input) input.click(); });
        zone.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); input.click(); }
        });
        input.addEventListener('change', () => { enqueue(input.files); input.value = ''; });
        zone.addEventListener('dragover', event => { event.preventDefault(); zone.classList.add('dragover'); });
        zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
        zone.addEventListener('drop', event => {
            event.preventDefault(); zone.classList.remove('dragover'); enqueue(event.dataTransfer.files);
        });
        render();
    });
})();
