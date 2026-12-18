@echo off
setlocal
pushd "%~dp0"
set "SHOP_PHP=%~dp0..\..\php\php.exe"
if not exist "%SHOP_PHP%" (
    echo Khong tim thay PHP cua XAMPP. Can dat du an trong XAMPP\htdocs.
    popd
    pause
    exit /b 1
)
"%SHOP_PHP%" scripts\setup.php
if errorlevel 1 (
    echo Cap nhat chua thanh cong. Kiem tra MySQL trong XAMPP va config/local.php.
    popd
    pause
    exit /b 1
)
echo Da cap nhat du lieu. Tai lai website bang Ctrl+F5.
popd
pause
