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
});
