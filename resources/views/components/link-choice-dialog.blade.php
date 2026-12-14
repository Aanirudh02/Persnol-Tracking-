{{--
    "What should happen to the link?" dialog for deleting linked records (credit/debt, its payments,
    and the expenses / incomes filed from it). Each choice is a card; the chosen value is posted in
    config.field.

    Client side: put data-link-choice='{"title","message","lines":[{label,detail}],"field","choices":[{value,label,detail,tone}]}'
    on a <form>; submitting it opens the dialog first.
    Server side: a controller returns back()->with('link_choice', [... same keys, plus action, method, carry]);
    the dialog opens on page load and posts a new form to config.action.
--}}
<dialog id="link-choice-dialog" aria-labelledby="link-choice-title" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-3xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-900/50 backdrop:backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white">
    <div class="space-y-4 p-6">
        <div class="flex items-start gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-lg text-amber-700" aria-hidden="true">🔗</span>
            <div class="min-w-0 space-y-1">
                <h2 id="link-choice-title" class="text-base font-black tracking-tight"></h2>
                <p id="link-choice-message" class="text-xs text-slate-600 dark:text-slate-300"></p>
            </div>
        </div>
        <ul id="link-choice-lines" class="hidden max-h-48 space-y-1.5 overflow-y-auto rounded-2xl border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-700 dark:bg-slate-800/60"></ul>
        <div id="link-choice-options" class="space-y-2"></div>
        <div class="flex justify-end">
            <button type="button" data-link-choice-cancel class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">Cancel</button>
        </div>
    </div>
</dialog>

@if(session('link_choice'))
    <script type="application/json" id="link-choice-pending">@json(session('link_choice'))</script>
@endif

<script>
    (() => {
        if (window.linkChoiceDialog) return;
        const dialog = document.getElementById('link-choice-dialog');
        const tones = {
            neutral: 'border-slate-200 hover:border-slate-400 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800',
            danger: 'border-rose-200 hover:border-rose-400 hover:bg-rose-50 dark:border-rose-900 dark:hover:bg-rose-950/40',
        };
        let resolveChoice = null;

        const close = (value) => {
            if (dialog.open) dialog.close();
            if (resolveChoice) { resolveChoice(value); resolveChoice = null; }
        };
        dialog.addEventListener('click', (event) => { if (event.target === dialog) close(null); });
        dialog.addEventListener('cancel', (event) => { event.preventDefault(); close(null); });
        dialog.querySelector('[data-link-choice-cancel]').addEventListener('click', () => close(null));

        /** Opens the dialog; resolves to the chosen value, or null when cancelled. */
        window.linkChoiceDialog = ({ title = '', message = '', lines = [], choices = [] } = {}) => {
            document.getElementById('link-choice-title').textContent = title;
            document.getElementById('link-choice-message').textContent = message;

            const list = document.getElementById('link-choice-lines');
            list.replaceChildren(...lines.map((line) => {
                const item = document.createElement('li');
                item.className = 'flex flex-wrap justify-between gap-x-3 gap-y-0.5';
                item.append(
                    Object.assign(document.createElement('span'), { className: 'font-semibold text-slate-800 dark:text-slate-100', textContent: line.label }),
                    Object.assign(document.createElement('span'), { className: 'text-slate-500 dark:text-slate-400', textContent: line.detail || '' }),
                );
                return item;
            }));
            list.classList.toggle('hidden', lines.length === 0);

            const options = document.getElementById('link-choice-options');
            options.replaceChildren(...choices.map((choice) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.linkChoiceValue = choice.value;
                button.className = `block w-full rounded-2xl border px-4 py-3 text-left transition ${tones[choice.tone] || tones.neutral}`;
                button.append(
                    Object.assign(document.createElement('span'), { className: `block text-sm font-bold ${choice.tone === 'danger' ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`, textContent: choice.label }),
                    Object.assign(document.createElement('span'), { className: 'mt-0.5 block text-xs text-slate-500 dark:text-slate-400', textContent: choice.detail || '' }),
                );
                button.addEventListener('click', () => close(choice.value));
                return button;
            }));

            return new Promise((resolve) => {
                if (resolveChoice) resolveChoice(null);
                resolveChoice = resolve;
                dialog.showModal();
                options.querySelector('button')?.focus();
            });
        };

        const setHidden = (form, name, value) => {
            let input = form.querySelector(`input[type="hidden"][name="${name}"]`);
            if (!input) {
                input = Object.assign(document.createElement('input'), { type: 'hidden', name });
                form.appendChild(input);
            }
            input.value = value;
        };

        // Forms marked data-link-choice ask first (capture phase: before any other submit handler).
        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || !form.dataset.linkChoice || form.dataset.linkChoiceMade === '1') return;
            event.preventDefault();
            event.stopImmediatePropagation();

            const config = JSON.parse(form.dataset.linkChoice);
            const value = await window.linkChoiceDialog(config);
            if (value === null) return;

            setHidden(form, config.field, value);
            form.dataset.linkChoiceMade = '1';
            form.requestSubmit ? form.requestSubmit() : form.submit();
            delete form.dataset.linkChoiceMade;
        }, true);

        // A server-side question (the delete was sent without an answer yet).
        const openPending = async () => {
            const pending = document.getElementById('link-choice-pending');
            if (!pending) return;
            const config = JSON.parse(pending.textContent);
            const value = await window.linkChoiceDialog(config);
            if (value === null) return;

            const form = Object.assign(document.createElement('form'), { method: 'POST', action: config.action });
            form.dataset.noFe = '';
            setHidden(form, '_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
            if (config.method && config.method !== 'POST') setHidden(form, '_method', config.method);
            Object.entries(config.carry || {}).forEach(([name, carried]) => setHidden(form, name, carried));
            setHidden(form, config.field, value);
            document.body.appendChild(form);
            form.submit();
        };
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', openPending) : openPending();
    })();
</script>
