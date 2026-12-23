/*
 * Client side validation. It only helps the user to see mistakes early. Everything here is checked again
 * on the server (app/Rules and app/Http/Requests), because anybody can switch JavaScript off.
 *
 * Fields say what they need with data-check="text|name|email|password|same|number|image".
 */
const MARKUP = /<\s*[a-z!/?]|(javascript|vbscript)\s*:|data\s*:\s*text\/html/i;
const HIDDEN = /[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f\u200b\u200e\u200f\u202a-\u202e\u2066-\u2069\ufeff]/;
const NAME = /^\p{L}[\p{L}\p{M} .'’@/-]{1,79}$/u;
const SIGNATURES = { jpg: [0xff, 0xd8, 0xff], png: [0x89, 0x50, 0x4e, 0x47], gif: [0x47, 0x49, 0x46, 0x38] };

const checks = {
    text(input) {
        const length = input.value.trim().length;
        const min = Number(input.dataset.min || 0);
        const max = Number(input.dataset.max || 5000);
        if (length < min || length > max) return `Please use ${min} to ${max} characters.`;
        if (MARKUP.test(input.value)) return 'HTML or script code is not allowed.';
        if (HIDDEN.test(input.value)) return 'The text contains hidden characters.';
    },
    name(input) {
        if (!NAME.test(input.value.trim())) return "Use 2 to 80 letters. Spaces and . ' @ / - are allowed.";
    },
    email(input) {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.value.trim())) return 'This is not a valid email address.';
    },
    password(input) {
        const value = input.value;
        const kinds = [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter((kind) => kind.test(value)).length;
        if ([...value].length < 10) return 'Use at least 10 characters.';
        if (kinds < 3) return 'Use at least 3 of these: small letters, capital letters, numbers, symbols.';
        if (/(.)\1{3,}/u.test(value)) return 'Do not repeat one character 4 times.';
    },
    same(input) {
        if (input.value !== input.form.elements[input.dataset.same].value) return 'The two passwords are not the same.';
    },
    number(input) {
        const value = Number(input.value);
        if (!Number.isInteger(value) || value < Number(input.min) || value > Number(input.max)) {
            return `Enter a whole number from ${input.min} to ${input.max}.`;
        }
    },
    // Looks at the first bytes of the file, so a renamed program is found before it is uploaded.
    async image(input) {
        const file = input.files[0];
        if (file.size > 2 * 1024 * 1024) return 'The image must be smaller than 2 MB.';
        const extension = file.name.split('.').pop().toLowerCase().replace('jpeg', 'jpg');
        const bytes = new Uint8Array(await file.slice(0, 8).arrayBuffer());
        const signature = SIGNATURES[extension];
        if (!signature || !signature.every((byte, i) => bytes[i] === byte)) return 'This is not a real JPG, PNG or GIF image.';
    },
};

async function problemWith(input) {
    const empty = input.type === 'file' ? input.files.length === 0 : input.value.trim() === '';
    if (empty) return input.required ? 'Please fill in this field.' : '';
    const check = checks[input.dataset.check];
    return (check && (await check(input))) || '';
}

function show(input, message) {
    let box = input.parentElement.querySelector('.js-error');
    if (!box) {
        box = document.createElement('div');
        box.className = 'js-error text-danger small';
        input.after(box);
    }
    box.textContent = message; // textContent, never innerHTML
    input.classList.toggle('is-invalid', message !== '');
}

document.querySelectorAll('form').forEach((form) => {
    const inputs = [...form.querySelectorAll('[data-check]')];
    inputs.forEach((input) => input.addEventListener('change', async () => show(input, await problemWith(input))));

    form.addEventListener('submit', async (event) => {
        if (inputs.length === 0) {
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) event.preventDefault();
            return;
        }
        event.preventDefault();
        const problems = await Promise.all(inputs.map(problemWith));
        inputs.forEach((input, i) => show(input, problems[i]));
        const first = problems.findIndex((problem) => problem !== '');
        if (first >= 0) inputs[first].focus();
        else form.submit(); // does not fire "submit" again
    });
});
