</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
<script>
    if(window.AOS) AOS.init({ duration: 250, once: true, disable:window.matchMedia('(prefers-reduced-motion: reduce)').matches });
    const menuToggle=document.getElementById('adminMenuToggle'),sidebar=document.getElementById('adminSidebar'),backdrop=document.getElementById('adminBackdrop');
    function adminMenu(open){sidebar.classList.toggle('show',open);sidebar.inert=window.innerWidth<992&&!open;backdrop.hidden=!open;menuToggle.setAttribute('aria-expanded',String(open));menuToggle.setAttribute('aria-label',open?'Đóng menu quản trị':'Mở menu quản trị');document.body.classList.toggle('admin-menu-open',open);}
    adminMenu(false);
    menuToggle.addEventListener('click',()=>adminMenu(menuToggle.getAttribute('aria-expanded')!=='true'));
    backdrop.addEventListener('click',()=>{adminMenu(false);menuToggle.focus();});
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&menuToggle.getAttribute('aria-expanded')==='true'){adminMenu(false);menuToggle.focus();}});
    window.addEventListener('resize',()=>adminMenu(false));
</script>
<script src="<?= BASE_URL ?>/assets/js/message-notifications.js?v=<?= filemtime(__DIR__.'/../../assets/js/message-notifications.js') ?>" defer></script>
</body>
</html>
