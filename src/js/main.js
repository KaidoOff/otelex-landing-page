document.addEventListener("DOMContentLoaded", function() {

    const burger = document.querySelector(".burger");
    const nav = document.querySelector(".nav");
    const links = document.querySelectorAll(".nav__list a");

    burger.addEventListener("click", () => {
        burger.classList.toggle("active");
        nav.classList.toggle("active");
        document.body.classList.toggle("no-scroll");
    });

    links.forEach(link => {
        link.addEventListener("click", () => {
            burger.classList.remove("active");
            nav.classList.remove("active");
            document.body.classList.remove("no-scroll");
        });
    });

    const cityBox = document.querySelector('.city-select');

    if (cityBox) {
        cityBox.addEventListener('click', function(e) {
            this.classList.toggle('active');
        });

        document.addEventListener('click', function(e) {
            if (!cityBox.contains(e.target)) {
                cityBox.classList.remove('active');
            }
        });
    }

    document.querySelectorAll('a[href^="#"]').forEach(link => {
        link.addEventListener("click", event => {
            const targetId = link.getAttribute("href");

            if (!targetId || targetId === "#") {
                return;
            }

            const target = document.querySelector(targetId);
            if (!target) {
                return;
            }

            event.preventDefault();

            const headerOffset = window.innerWidth <= 768 ? 20 : 90;
            const targetPosition = target.getBoundingClientRect().top + window.scrollY - headerOffset;

            window.scrollTo({
                top: Math.max(0, targetPosition),
                behavior: "smooth"
            });

            history.pushState(null, "", targetId);

            burger.classList.remove("active");
            nav.classList.remove("active");
            document.body.classList.remove("no-scroll");
        });
    });
});

// ===================

function openModal(id) {
    document.querySelector(`#${id}`).classList.add("active");
    document.querySelector("[data-modal-overlay]").classList.add("active");
}

function closeModal() {
    document.querySelectorAll(".modal").forEach(m => m.classList.remove("active"));
    document.querySelector("[data-modal-overlay]").classList.remove("active");
}

document.querySelectorAll("[data-modal-close]").forEach(btn => {
    btn.addEventListener("click", closeModal);
});

document.querySelector("[data-modal-overlay]").addEventListener("click", closeModal);

document.querySelectorAll("[data-open-form]").forEach(btn => {
    btn.addEventListener("click", () => openModal("modal-form"));
});


// =================

function phoneMask(input) {
    input.addEventListener("keydown", onKeyDown);
    input.addEventListener("input", onInput);

    function onKeyDown(e) {
        let pos = input.selectionStart;

        if (e.key === "Backspace" && pos > 0 && /\D/.test(input.value[pos - 1])) {
            while (pos > 0 && /\D/.test(input.value[pos - 1])) pos--;
            input.setSelectionRange(pos, pos);
        }
    }

    function onInput() {
        let digits = input.value.replace(/\D/g, "");

        if (digits.startsWith("8")) digits = "7" + digits.slice(1);

        digits = digits.slice(0, 11);

        let masked = "";
        if (digits.length > 0) masked = "+7";
        if (digits.length > 1) masked += " (" + digits.slice(1, 4);
        if (digits.length >= 4) masked += ") " + digits.slice(4, 7);
        if (digits.length >= 7) masked += "-" + digits.slice(7, 9);
        if (digits.length >= 9) masked += "-" + digits.slice(9, 11);

        const typingAtEnd = input.selectionStart === input.value.length;

        input.value = masked;

        if (typingAtEnd) {
            input.setSelectionRange(masked.length, masked.length);
            return;
        }

        let pos = input.selectionStart;
        while (pos < masked.length && /\D/.test(masked[pos])) pos++;
        input.setSelectionRange(pos, pos);
    }
}

phoneMask(document.querySelector("#phone-input"));


// =================

const formBtn = document.querySelector("#send-request");
const errContact = document.querySelector("#error-contact");
const errPhone = document.querySelector("#error-phone");
const errPrivacy = document.querySelector("#error-privacy");

function clearErrors() {
    errContact.textContent = "";
    errPhone.textContent = "";
    errPrivacy.textContent = "";
}

formBtn.addEventListener("click", async (e) => {
    e.preventDefault();
    clearErrors();

    const phone = document.querySelector("#phone-input").value.trim();
    const contact = document.querySelector("input[name='contact']:checked");
    const privacy = document.querySelector("input[name='privacy']").checked;

    if (!contact) {
        errContact.textContent = "Выберите способ связи";
        return;
    }

    if (phone.length < 18) {
        errPhone.textContent = "Введите корректный номер";
        return;
    }

    if (!privacy) {
        errPrivacy.textContent = "Подтвердите согласие с политикой конфиденциальности";
        return;
    }

    const formData = new FormData();
    formData.append("phone", phone);
    formData.append("contact", contact.value);
    formData.append("privacy", privacy ? "on" : "");

    try {
        const response = await fetch("send.php", {
            method: "POST",
            body: formData
        });

        const result = await response.json();

        if (result.success) {
            closeModal();
            setTimeout(() => openModal("modal-thanks"), 200);

            document.querySelector("#phone-input").value = "";
            document.querySelector("input[name='privacy']").checked = false;
            if (contact) contact.checked = false;

        } else {
            errPhone.textContent = "Ошибка при отправке. Попробуйте позже.";
        }

    } catch (err) {
        errPhone.textContent = "Сервер недоступен.";
    }
});
