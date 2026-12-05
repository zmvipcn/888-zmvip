@echo off
chcp 65001 >nul
echo ============================================
echo   清除所有缓存并验证文件状态
echo ============================================

echo.
echo [1/5] 检查Transfers.php状态...
for %%A in ("z:\www\wwwroot\888.zmvip.cn\app\controller\Transfers.php") do (
    echo   文件大小: %%~zA bytes
    echo   修改时间: %%~tA
)

echo.
echo [2/5] 检查Api.php状态...
for %%A in ("z:\www\wwwroot\888.zmvip.cn\app\controller\Api.php") do (
    echo   文件大小: %%~zA bytes
    echo   修改时间: %%~tA
)

echo.
echo [3/5] 清除runtime缓存...
if exist "z:\www\wwwroot\888.zmvip.cn\runtime\cache" (
    del /q "z:\www\wwwroot\888.zmvip.cn\runtime\cache\*.*" >nul 2>&1
    echo   ✓ cache目录已清空
) else (
    echo   ○ cache目录不存在
)

if exist "z:\www\wwwroot\888.zmvip.cn\runtime\temp" (
    del /q "z:\www\wwwroot\888.zmvip.cn\runtime\temp\*.*" >nul 2>&1
    echo   ✓ temp目录已清空
) else (
    echo   ○ temp目录不存在
)

echo.
echo [4/5] 检查文件编码（BOM）...
powershell -Command "$bytes = [System.IO.File]::ReadAllBytes('z:\www\wwwroot\888.zmvip.cn\app\controller\Transfers.php'); if ($bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF) { Write-Host '   ⚠️ Transfers.php 有BOM头' } else { Write-Host '   ✓ Transfers.php 无BOM头' }"

echo.
echo [5/5] 验证PHP语法...
echo   （跳过 - PHP命令行不可用）

echo.
echo ============================================
echo   完成！请刷新浏览器测试
echo ============================================
pause
