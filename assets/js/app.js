document.addEventListener("DOMContentLoaded", function () {
    const imeiInput = document.querySelector("[data-imei-input]");
    const counter = document.querySelector("[data-imei-counter]");
    const form = imeiInput && imeiInput.closest ? imeiInput.closest("form") : null;

    if (imeiInput && counter) {
        const updateCounter = function () {
            imeiInput.value = String(imeiInput.value || "").replace(/\D/g, "").slice(0, 15);
            counter.textContent = imeiInput.value.length + "/15";
            updateAllGenButtonsState();
        };
        imeiInput.addEventListener("input", updateCounter);
        updateCounter();
    }

    function onlyDigits(s) {
        return String(s || "").replace(/\D/g, "").slice(0, 15);
    }

    function padLeft(num, length, pad) {
        let str = String(num);
        while (str.length < length) {
            str = String(pad) + str;
        }
        return str.slice(-length);
    }

    function randomInt(min, max) {
        return Math.floor(Math.random() * (max - min + 1)) + min;
    }

    function calcLuhnDigit(first14) {
        const digits = onlyDigits(first14).slice(0, 14).split("");
        if (digits.length < 14) return "";
        let sum = 0;
        for (let i = 0; i < 14; i++) {
            let d = parseInt(digits[i], 10);
            if (i % 2 === 1) {
                d *= 2;
                if (d > 9) d -= 9;
            }
            sum += d;
        }
        const mod = sum % 10;
        return String(mod === 0 ? 0 : 10 - mod);
    }

    function generateVariant(base, mode) {
        const clean = onlyDigits(base);
        if (clean.length < 8) return null;
        const tac8 = clean.slice(0, 8);
        let tac8Effective = tac8;
        let snr6;
        switch (mode) {
            case "next":
                if (clean.length >= 14) {
                    const current = parseInt(clean.slice(8, 14), 10) || 0;
                    snr6 = padLeft((current + 1) % 1000000, 6, "0");
                } else {
                    snr6 = padLeft(randomInt(0, 999999), 6, "0");
                }
                break;
            case "prev":
                if (clean.length >= 14) {
                    const current = parseInt(clean.slice(8, 14), 10) || 0;
                    snr6 = padLeft((current - 1 + 1000000) % 1000000, 6, "0");
                } else {
                    snr6 = padLeft(randomInt(0, 999999), 6, "0");
                }
                break;
            case "full-random":
                tac8Effective = clean.slice(0, 6) + padLeft(randomInt(0, 99), 2, "0");
                snr6 = padLeft(randomInt(0, 999999), 6, "0");
                break;
            case "random":
            default:
                snr6 = padLeft(randomInt(0, 999999), 6, "0");
                break;
        }
        const first14 = tac8Effective + snr6;
        const sp = calcLuhnDigit(first14);
        if (sp === "") return null;
        return first14 + sp;
    }

    function updateAllGenButtonsState() {
        document.querySelectorAll("[data-gen-mode]").forEach(function (btn) {
            const base = pickBaseForButton(btn);
            const ok = base && onlyDigits(base).length >= 8;
            if (ok) {
                btn.removeAttribute("disabled");
            } else {
                btn.setAttribute("disabled", "disabled");
            }
        });
    }

    function pickBaseForButton(btn) {
        const source = btn.getAttribute("data-base-source");
        if (source === "seed") {
            return btn.getAttribute("data-base-seed") || "";
        }
        if (imeiInput) {
            return imeiInput.value;
        }
        return "";
    }

    function setGenResult(targetEl, value) {
        if (!targetEl) return;
        if (targetEl.tagName === "INPUT") {
            targetEl.value = value;
        } else {
            targetEl.textContent = value || "—";
        }
        targetEl.classList.remove("generated-flash");
        void targetEl.offsetWidth;
        targetEl.classList.add("generated-flash");
        setTimeout(function () {
            targetEl.classList.remove("generated-flash");
        }, 550);
    }

    function getGenResultValue(targetEl) {
        if (!targetEl) return "";
        if (targetEl.tagName === "INPUT") {
            return onlyDigits(targetEl.value);
        }
        return onlyDigits(targetEl.textContent || "");
    }

    document.querySelectorAll("[data-gen-mode]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            const mode = btn.getAttribute("data-gen-mode") || "random";
            const base = pickBaseForButton(btn);
            const row = btn.closest(".gen-row");
            const out = row ? row.querySelector("[data-gen-result]") : null;
            const newValue = generateVariant(base, mode);
            if (!newValue) return;
            setGenResult(out, newValue);
        });
    });

    document.querySelectorAll("[data-consult-generated]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            const row = btn.closest(".gen-row");
            const out = row ? row.querySelector("[data-gen-result]") : null;
            const val = getGenResultValue(out);
            if (val.length < 8) return;
            if (imeiInput) {
                imeiInput.value = val;
                if (counter) {
                    counter.textContent = imeiInput.value.length + "/15";
                }
            }
            if (form) {
                form.submit();
            } else if (imeiInput) {
                const frm = imeiInput.closest("form");
                if (frm) frm.submit();
            }
        });
    });

    updateAllGenButtonsState();
});
