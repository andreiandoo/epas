@echo off
setlocal enabledelayedexpansion

:: ============================================================
:: Deploy ambilet.ro Script
:: Pushes ambilet folder contents to ambilet branch root
:: Target: ambilet.ro (cPanel git deploy)
:: ============================================================

:: Anchor all relative paths to this script's folder (epas repo root),
:: so the script works no matter what the current directory is.
cd /d "%~dp0"

set "SOURCE_DIR=resources\marketplaces\ambilet"
set "TARGET_BRANCH=ambilet"
set "TEMP_DIR=%TEMP%\ambilet-deploy-%RANDOM%"
set "REPO_URL=https://github.com/andreiandoo/epas.git"

echo.
echo ========================================
echo   ambilet.ro Deploy Script
echo ========================================
echo.

:: Check if we're in the right directory
if not exist "%SOURCE_DIR%" (
    echo [ERROR] Source directory not found: %~dp0%SOURCE_DIR%
    echo This script must live in the epas repo root, next to the resources\ folder.
    exit /b 1
)

:: Get commit message from argument or use default
set "COMMIT_MSG=%~1"
if "%COMMIT_MSG%"=="" (
    :: %DATE%/%TIME% are always available; wmic is deprecated/removed on newer Windows.
    set "COMMIT_MSG=Deploy ambilet %DATE% %TIME%"
)

echo [1/7] Creating temporary directory...
mkdir "%TEMP_DIR%" 2>nul
if errorlevel 1 (
    echo [ERROR] Failed to create temp directory
    exit /b 1
)

echo [2/7] Cloning ambilet branch...
git clone --branch %TARGET_BRANCH% --single-branch --depth 1 "%REPO_URL%" "%TEMP_DIR%" 2>nul
if errorlevel 1 (
    echo       Branch doesn't exist, creating new orphan branch...
    git clone --depth 1 "%REPO_URL%" "%TEMP_DIR%"
    cd /d "%TEMP_DIR%"
    git checkout --orphan %TARGET_BRANCH%
    git rm -rf . >nul 2>&1
) else (
    cd /d "%TEMP_DIR%"
    :: Clean existing files except .git
    for /f "delims=" %%i in ('dir /b /a-d 2^>nul') do del "%%i" 2>nul
    for /f "delims=" %%i in ('dir /b /ad 2^>nul ^| findstr /v /i "^\.git$ ^data$"') do rd /s /q "%%i" 2>nul
)

echo [3/7] Copying marketplace files...
cd /d "%~dp0"
xcopy "%SOURCE_DIR%\*" "%TEMP_DIR%\" /E /Y /Q /H >nul
if errorlevel 1 (
    echo [ERROR] Failed to copy files
    rd /s /q "%TEMP_DIR%"
    exit /b 1
)

:: Rebuild Tailwind CSS (scans PHP/JS for used classes)
cd /d "%TEMP_DIR%"
call :rebuild_tailwind

:: Minify JS and CSS
cd /d "%TEMP_DIR%"
call :minify_assets

:: Write deploy timestamp so there's always a change to push (triggers server webhook).
:: Uses cmd built-ins %DATE%/%TIME% (always present) instead of the deprecated wmic.
cd /d "%TEMP_DIR%"
echo %DATE% %TIME% > .deploy-timestamp

:: Unique token for THIS deploy, written to a web-readable file. After pushing we
:: poll ambilet.ro for it, so we know cPanel's auto-pull has actually landed
:: before we reset OPcache. The old code just slept 8 seconds and reset blindly —
:: when the pull took longer, the reset flushed the cache while the OLD files
:: were still on disk, PHP re-cached the old bytecode, and the deploy looked like
:: it did nothing until you ran the script a second time.
set "DEPLOY_TOKEN=%RANDOM%%RANDOM%%RANDOM%"
echo %DEPLOY_TOKEN%> deploy-version.txt

echo [5/7] Staging changes...
git add -A

echo [6/7] Committing changes...
git commit -m "%COMMIT_MSG%"
if errorlevel 1 (
    echo [ERROR] Commit failed
    cd /d "%~dp0"
    rd /s /q "%TEMP_DIR%"
    exit /b 1
)

echo [7/7] Pushing to remote...
git push -u origin %TARGET_BRANCH% --force
if errorlevel 1 (
    echo [ERROR] Push failed. Check your credentials.
    cd /d "%~dp0"
    rd /s /q "%TEMP_DIR%"
    exit /b 1
)

echo [8/8] Waiting for cPanel to pull this deploy, then resetting OPcache...
set "DEPLOY_LANDED=0"
for /l %%i in (1,1,30) do (
    if "!DEPLOY_LANDED!"=="0" (
        timeout /t 3 /nobreak >nul
        curl -s "https://ambilet.ro/deploy-version.txt?cb=%%i%RANDOM%" 2>nul | findstr /c:"%DEPLOY_TOKEN%" >nul 2>&1
        if not errorlevel 1 (
            set "DEPLOY_LANDED=1"
            echo       Files landed on server after ~%%i checks.
        )
    )
)

if "!DEPLOY_LANDED!"=="1" (
    curl -s -o nul -w "       opcache-reset HTTP %%{http_code}\n" "https://ambilet.ro/opcache-reset.php?t=deploy" 2>nul
) else (
    echo       [WARN] Could not confirm the pull within 90s.
    echo       [WARN] Resetting OPcache anyway - if the changes are not visible, open:
    echo       [WARN]   https://ambilet.ro/opcache-reset.php?t=manual
    curl -s -o nul -w "       opcache-reset HTTP %%{http_code}\n" "https://ambilet.ro/opcache-reset.php?t=deploy" 2>nul
)

echo.
echo ========================================
echo   Deploy completed successfully!
echo   Branch: %TARGET_BRANCH%
echo   Target: ambilet.ro
echo   Message: %COMMIT_MSG%
echo ========================================
echo.

:: Cleanup
cd /d "%~dp0"
rd /s /q "%TEMP_DIR%"

exit /b 0


:: ============================================================
:: Subroutine: Rebuild Tailwind CSS per-page bundles
:: ============================================================
:rebuild_tailwind
where tailwindcss >nul 2>&1
if errorlevel 1 (
    echo [3.5/7] [SKIP] tailwindcss not found. Install with: npm install -g tailwindcss
    goto :eof
)
echo [3.5/7] Rebuilding Tailwind CSS bundles...

:: Create bundles output directory
if not exist "assets\css\bundles" mkdir "assets\css\bundles"

:: Build per-page CSS bundles (Tailwind + custom CSS combined)
set "BUNDLE_COUNT=0"
for %%b in (home event listing single checkout auth account organizer static error) do (
    if exist "assets\css\build\tailwind.%%b.cjs" (
        call tailwindcss -c assets\css\build\tailwind.%%b.cjs -i assets\css\build\input-%%b.css -o assets\css\bundles\%%b.css --minify 2>nul
        if exist "assets\css\bundles\%%b.css" (
            set /a BUNDLE_COUNT+=1
        ) else (
            echo       [WARN] Failed to build bundle: %%b
        )
    )
)
echo       !BUNDLE_COUNT! CSS bundles built.

:: Also build legacy fallback (full tailwind.min.css) in case any page misses $cssBundle
if exist "tailwind.config.cjs" (
    call tailwindcss -c tailwind.config.cjs -i assets\css\tailwind-input.css -o assets\css\tailwind.min.css --minify 2>nul
    if exist "assets\css\tailwind.min.css" (
        echo       Legacy tailwind.min.css also built as fallback.
    )
)
goto :eof


:: ============================================================
:: Subroutine: Minify JS and CSS assets
:: ============================================================
:minify_assets
echo [4/7] Minifying assets...

where terser >nul 2>&1
if errorlevel 1 (
    echo       [SKIP] terser not found. Install with: npm install -g terser
    goto :eof
)

set "MINIFIED=0"
for /r "assets\js" %%f in (*.js) do call :minify_one_js "%%f" "%%~nxf"

echo       JS: !MINIFIED! files minified.

:: Minify CSS (bundles are already minified by tailwindcss --minify, but minify custom.css fallback)
where cleancss >nul 2>&1
if not errorlevel 1 (
    if exist "assets\css\custom.css" (
        call cleancss -o "assets\css\custom.css.tmp" "assets\css\custom.css" 2>nul
        if exist "assets\css\custom.css.tmp" (
            move /y "assets\css\custom.css.tmp" "assets\css\custom.css" >nul
            echo       CSS: custom.css minified.
        )
    )
)

:: Combine custom.css + tailwind.min.css into single styles.css (reduces critical path by 1 request)
if exist "assets\css\custom.css" (
    if exist "assets\css\tailwind.min.css" (
        copy /b "assets\css\custom.css"+"assets\css\tailwind.min.css" "assets\css\styles.css" >nul
        echo       CSS: combined custom.css + tailwind.min.css into styles.css
    )
)
goto :eof


:: ============================================================
:: Subroutine: Minify a single JS file
:: ============================================================
:minify_one_js
:: icons.js must stay as written: includes/icons.php (amb_icon) reads the JSON
:: between its /*AMB_ICONS_JSON*/ markers, which terser would strip.
if /i "%~2"=="icons.js" goto :eof
call terser "%~1" --compress --mangle -o "%~1.tmp" 2>nul
if exist "%~1.tmp" (
    move /y "%~1.tmp" "%~1" >nul
    set /a MINIFIED+=1
) else (
    echo       [WARN] Failed to minify %~2
)
goto :eof
