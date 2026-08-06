document.addEventListener("DOMContentLoaded", function () {
    const imeiInput = document.querySelector("[data-imei-input]");
    const counter = document.querySelector("[data-imei-counter]");

    if (!imeiInput || !counter) {
        return;
    }

    const updateCounter = function () {
        imeiInput.value = imeiInput.value.replace(/\D/g, "").slice(0, 15);
        counter.textContent = imeiInput.value.length + "/15";
    };

    imeiInput.addEventListener("input", updateCounter);
    updateCounter();

    /* =========================================================
       BOTÓN "🎲 ALEATORIO" → genera otro IMEI válido con MISMO TAC
       ========================================================= */
    function luhnDigitOf14(str14) {
        let sum = 0;
        for (let i = 0; i < 14; i++) {
            let d = parseInt(str14.charAt(i), 10);
            if (i % 2 === 1) { // positions 2,4,6,8,10,12,14 (1-indexed = odd) -> double
                d *= 2;
                if (d > 9) d -= 9;
            }
            sum += d;
        }
        return (10 - (sum % 10)) % 10;
    }

    function pad(s, n, ch) {
        s = String(s);
        while (s.length < n) s = ch + s;
        return s;
    }

    const btnRandom = document.querySelector("button[data-gen-mode='random']");
    const elGenResult = document.querySelector("[data-gen-result]");
    const btnConsultGen = document.querySelector("button[data-consult-generated]");
    const mainForm = document.querySelector("form[data-main-form]") || imeiInput.closest("form");

    if (btnRandom && elGenResult) {
        // Inicialmente boton consultar deshabilitado
        if (btnConsultGen) {
            btnConsultGen.disabled = true;
            btnConsultGen.style.opacity = "0.55";
            btnConsultGen.style.pointerEvents = "none";
        }

        btnRandom.addEventListener("click", function () {
            const seed = (btnRandom.getAttribute("data-base-seed") || "").replace(/\D/g, "");
            if (seed.length < 8) {
                return;
            }
            const tac = seed.slice(0, 8);
            // 6 digitos serial random (000000 - 999999)
            const serial = pad(Math.floor(Math.random() * 1_000_000), 6, "0");
            const first14 = tac + serial;
            const check = luhnDigitOf14(first14);
            const fullImei = first14 + String(check);

            elGenResult.textContent = fullImei;
            elGenResult.dataset.value = fullImei;

            if (btnConsultGen) {
                btnConsultGen.disabled = false;
                btnConsultGen.style.opacity = "1";
                btnConsultGen.style.pointerEvents = "auto";
            }
        });
    }

    /* =========================================================
       BOTÓN "CONSULTAR" (del IMEI generado) → rellena + submit
       ========================================================= */
    if (btnConsultGen && imeiInput && mainForm) {
        btnConsultGen.addEventListener("click", function () {
            const value = (elGenResult.dataset.value || elGenResult.textContent || "").replace(/\D/g, "");
            if (value.length !== 15) return;
            imeiInput.value = value;
            updateCounter();
            mainForm.submit();
        });
    }

    /* =========================================================
       SISTEMA DE PESTAÑAS (TABS)
       ========================================================= */
    const tabBtns = document.querySelectorAll(".tab-btn");
    const tabContents = document.querySelectorAll(".tab-content");

    tabBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            const target = btn.dataset.tab;

            tabBtns.forEach(b => b.classList.remove("active"));
            tabContents.forEach(c => c.classList.remove("active"));

            btn.classList.add("active");
            document.getElementById(`tab-${target}`).classList.add("active");
        });
    });

    /* =========================================================
       BÚSQUEDA POR MODELO (TYPEAHEAD CON FILTRADO EN VIVO)
       ========================================================= */
    const typeaheadWrapper = document.querySelector("[data-typeahead-wrapper]");
    const typeaheadInput = document.querySelector("[data-typeahead-input]");
    const typeaheadDropdown = document.querySelector("[data-typeahead-dropdown]");
    const typeaheadSpinner = document.querySelector("[data-typeahead-spinner]");
    const hiddenBrand = document.querySelector("[data-hidden-brand]");
    const hiddenModel = document.querySelector("[data-hidden-model]");
    const hiddenVariant = document.querySelector("[data-hidden-variant]");
    const hiddenTac = document.querySelector("[data-hidden-tac]");
    const modelGenContainer = document.querySelector("[data-model-gen-container]");
    const formModelSearch = document.getElementById("form-model-search");

    let typeaheadResults = [];
    let typeaheadActiveIndex = -1;
    let debounceTimer = null;

    function closeTypeahead() {
        typeaheadDropdown.classList.remove("open");
        typeaheadDropdown.innerHTML = "";
        typeaheadActiveIndex = -1;
        typeaheadResults = [];
    }

    function renderTypeaheadResults(results) {
        typeaheadResults = results;
        typeaheadActiveIndex = -1;

        if (results.length === 0) {
            typeaheadDropdown.innerHTML = '<div class="typeahead-empty">Sin resultados. Intenta con otras palabras.</div>';
            typeaheadDropdown.classList.add("open");
            return;
        }

        const q = typeaheadInput.value.trim().toLowerCase();
        const terms = q.split(/\s+/).filter(t => t.length > 0);

        function highlight(text) {
            if (terms.length === 0) return text;
            let result = text;
            terms.forEach(term => {
                const regex = new RegExp(`(${term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
                result = result.replace(regex, '<mark>$1</mark>');
            });
            return result;
        }

        typeaheadDropdown.innerHTML = results.map((r, i) => {
            const fullText = `${r.brand} ${r.model} ${r.variant}`;
            return `
                <div class="typeahead-item" data-index="${i}" role="option" aria-selected="false">
                    <div class="typeahead-item-main">${highlight(fullText)}</div>
                    <div class="typeahead-item-sub">
                        <span class="typeahead-badge">${highlight(r.brand)}</span>
                        <span class="typeahead-badge typeahead-badge-tac">TAC: ${r.tac}</span>
                    </div>
                </div>
            `;
        }).join("");

        typeaheadDropdown.classList.add("open");

        typeaheadDropdown.querySelectorAll(".typeahead-item").forEach(item => {
            item.addEventListener("mousedown", (e) => {
                e.preventDefault();
                const idx = parseInt(item.dataset.index, 10);
                selectTypeaheadResult(idx);
            });
            item.addEventListener("mouseenter", () => {
                setTypeaheadActive(parseInt(item.dataset.index, 10));
            });
        });
    }

    function setTypeaheadActive(index) {
        const items = typeaheadDropdown.querySelectorAll(".typeahead-item");
        items.forEach((it, i) => {
            if (i === index) {
                it.classList.add("active");
                it.setAttribute("aria-selected", "true");
                it.scrollIntoView({ block: "nearest" });
            } else {
                it.classList.remove("active");
                it.setAttribute("aria-selected", "false");
            }
        });
        typeaheadActiveIndex = index;
    }

    function selectTypeaheadResult(index) {
        const r = typeaheadResults[index];
        if (!r) return;

        hiddenBrand.value = r.brand;
        hiddenModel.value = r.model;
        hiddenVariant.value = r.variant;
        hiddenTac.value = r.tac;

        typeaheadInput.value = `${r.brand} ${r.model} ${r.variant}`;
        closeTypeahead();

        generateModelImei(r.tac);
        modelGenContainer.style.display = "flex";

        formModelSearch.submit();
    }

    if (typeaheadInput) {
        typeaheadInput.addEventListener("input", () => {
            const q = typeaheadInput.value.trim();
            clearTimeout(debounceTimer);

            if (q.length < 2) {
                typeaheadSpinner.classList.remove("show");
                closeTypeahead();
                return;
            }

            typeaheadSpinner.classList.add("show");

            debounceTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`api.php?action=searchDevices&q=${encodeURIComponent(q)}&limit=50`);
                    const data = await res.json();
                    renderTypeaheadResults(Array.isArray(data) ? data : []);
                } catch (err) {
                    renderTypeaheadResults([]);
                } finally {
                    typeaheadSpinner.classList.remove("show");
                }
            }, 250);
        });

        typeaheadInput.addEventListener("focus", () => {
            const q = typeaheadInput.value.trim();
            if (q.length >= 2 && typeaheadResults.length > 0) {
                renderTypeaheadResults(typeaheadResults);
            }
        });

        typeaheadInput.addEventListener("keydown", (e) => {
            if (!typeaheadDropdown.classList.contains("open")) return;
            const items = typeaheadDropdown.querySelectorAll(".typeahead-item");
            if (items.length === 0) return;

            if (e.key === "ArrowDown") {
                e.preventDefault();
                const next = typeaheadActiveIndex + 1 >= items.length ? 0 : typeaheadActiveIndex + 1;
                setTypeaheadActive(next);
            } else if (e.key === "ArrowUp") {
                e.preventDefault();
                const prev = typeaheadActiveIndex - 1 < 0 ? items.length - 1 : typeaheadActiveIndex - 1;
                setTypeaheadActive(prev);
            } else if (e.key === "Enter") {
                if (typeaheadActiveIndex >= 0) {
                    e.preventDefault();
                    selectTypeaheadResult(typeaheadActiveIndex);
                }
            } else if (e.key === "Escape") {
                closeTypeahead();
            }
        });

        document.addEventListener("click", (e) => {
            if (!typeaheadWrapper.contains(e.target)) {
                closeTypeahead();
            }
        });
    }

    function generateModelImei(tac) {
        const tac8 = tac.slice(0, 8);
        const fac = tac8.slice(6, 8);
        const serial = pad(Math.floor(Math.random() * 1000000), 6, "0");
        const sp = "0";

        const first14 = tac8 + serial;
        const check = luhnDigitOf14(first14);
        const fullImei = first14 + String(check);

        const elTac = document.querySelector("[data-val-tac]");
        const elFac = document.querySelector("[data-val-fac]");
        const elSnr = document.querySelector("[data-val-snr]");
        const elSp = document.querySelector("[data-val-sp]");
        if (elTac) elTac.textContent = tac8;
        if (elFac) elFac.textContent = fac;
        if (elSnr) elSnr.textContent = serial;
        if (elSp) elSp.textContent = sp;

        const elResult = document.querySelector("[data-model-gen-result]");
        if (elResult) {
            elResult.textContent = fullImei;
            elResult.dataset.value = fullImei;
        }
    }

    const btnGenModel = document.querySelector("[data-btn-gen-model-imei]");
    if (btnGenModel) {
        btnGenModel.addEventListener("click", () => {
            const tac = hiddenTac.value;
            if (tac) {
                generateModelImei(tac);
            }
        });
    }

    const copyBtn = document.querySelector("[data-copy-btn]");
    if (copyBtn) {
        copyBtn.addEventListener("click", () => {
            const imei = document.querySelector("[data-model-gen-result]").dataset.value;
            if (!imei) return;
            navigator.clipboard.writeText(imei);

            const originalText = copyBtn.textContent;
            copyBtn.textContent = "✅";
            setTimeout(() => copyBtn.textContent = originalText, 2000);
        });
    }

    // Inicialización si ya hay un modelo seleccionado (post-back)
    if (hiddenTac && hiddenTac.value && modelGenContainer) {
        generateModelImei(hiddenTac.value);
    }

    /* =========================================================
       MODO OSCURO / CLARO (THEME TOGGLE)
       - No crashea aunque el switch no exista en la página
       - Sincroniza con lo que sea que setee el script anti-FOUC del head
       - Escucha cambios de `storage` para reflejar el tema en pestañas abiertas simultáneas
       ========================================================= */
    (function initThemeSystem() {
        try {
            const THEME_KEY = 'theme';
            const ATTR = 'data-theme';
            const DEFAULT_THEME = 'light';

            function getStoredTheme() {
                try { return localStorage.getItem(THEME_KEY); } catch (e) { return null; }
            }
            function setStoredTheme(v) {
                try { localStorage.setItem(THEME_KEY, v); } catch (e) {}
            }
            function getCurrentAttr() {
                return (document.documentElement.getAttribute(ATTR) || DEFAULT_THEME).toLowerCase();
            }
            function applyTheme(theme, pushToStorage) {
                const normalized = (theme === 'dark') ? 'dark' : DEFAULT_THEME;
                document.documentElement.setAttribute(ATTR, normalized);
                if (pushToStorage) setStoredTheme(normalized);
                const sw = document.querySelector('[data-theme-toggle]');
                if (sw) {
                    const shouldBeChecked = normalized === 'dark';
                    if (sw.checked !== shouldBeChecked) sw.checked = shouldBeChecked;
                }
            }

            // Paso 1 · Asegurar que el documentElement tenga theme (puede venir del anti-FOUC head script, o no)
            const stored = getStoredTheme();
            const alreadySet = getCurrentAttr();
            if (stored && alreadySet !== stored.toLowerCase()) {
                applyTheme(stored, false);
            } else if (!stored && alreadySet !== DEFAULT_THEME) {
                applyTheme(DEFAULT_THEME, true);
            } else {
                // Ya está definido el attr (por script anti-FOUC head): solo sync checkbox
                applyTheme(alreadySet, false);
            }

            // Paso 2 · Attach listener al switch (solo si existe en la página)
            const toggleSwitch = document.querySelector('[data-theme-toggle]');
            if (toggleSwitch) {
                const syncCheckbox = function () {
                    const now = getCurrentAttr();
                    toggleSwitch.checked = now === 'dark';
                };
                syncCheckbox();
                toggleSwitch.addEventListener('change', function (e) {
                    applyTheme(e.target.checked ? 'dark' : DEFAULT_THEME, true);
                }, false);
            }

            // Paso 3 · Cross-tab sync (si cambias tema en una pestaña, se actualiza en todas)
            window.addEventListener('storage', function (e) {
                if (e.key === THEME_KEY && e.newValue) {
                    applyTheme(e.newValue, false);
                }
            });
        } catch (err) {
            // Theme no funciona, no romper el resto del JS
            if (window.console && console.warn) console.warn('[theme] init failed', err);
        }
    })();

    /* =========================================================
       BOTÓN OJITO PARA VER/OCULTAR CONTRASEÑA (password-wrap)
       ========================================================= */
    const initPasswordEye = function () {
        document.querySelectorAll('.password-wrap').forEach(function (wrap) {
            const input = wrap.querySelector('input[type="password"], input[data-password-input]');
            const btn = wrap.querySelector('.password-eye-btn');
            if (!input || !btn || btn.dataset.__eyeInit === '1') return;
            btn.dataset.__eyeInit = '1';
            const updateIcon = function () {
                const show = input.getAttribute('type') === 'text';
                btn.innerHTML = show
                    ? '<span aria-hidden="true">🙈</span><span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">Ocultar contraseña</span>'
                    : '<span aria-hidden="true">👁️</span><span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">Mostrar contraseña</span>';
                btn.setAttribute('aria-label', show ? 'Ocultar caracteres de la contraseña' : 'Mostrar caracteres de la contraseña');
                btn.setAttribute('title', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
            };
            updateIcon();
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const wasPassword = input.getAttribute('type') === 'password';
                input.setAttribute('type', wasPassword ? 'text' : 'password');
                updateIcon();
                try { input.focus(); } catch (_) {}
                const pos = (input.value || '').length;
                if (typeof input.setSelectionRange === 'function') {
                    try { input.setSelectionRange(pos, pos); } catch (_) {}
                }
            });
        });
    };
    initPasswordEye();
    // Reinit en AJAX / inserts si fuera necesario
    document.addEventListener('click', function () { setTimeout(initPasswordEye, 30); }, { capture: false, passive: true });
});
