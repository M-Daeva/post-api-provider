<div id="chat-widget" class="fixed bottom-5 right-5 z-50">
    <button id="chat-toggle" type="button" aria-label="Open support chat"
        class="flex h-14 w-14 items-center justify-center rounded-full bg-indigo-600 text-2xl text-white shadow-lg hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
        💬
    </button>

    <div id="chat-panel" class="absolute bottom-16 right-0 hidden w-80 flex-col overflow-hidden rounded-xl bg-white shadow-xl ring-1 ring-gray-200 sm:w-96 dark:bg-gray-900 dark:ring-gray-700">
        <div class="flex items-center justify-between bg-indigo-600 px-4 py-3">
            <p class="text-sm font-semibold text-white">Support chat</p>
            <button id="chat-close" type="button" aria-label="Close chat" class="text-white/80 hover:text-white">✕</button>
        </div>

        <div id="chat-messages" class="flex h-80 flex-col gap-3 overflow-y-auto bg-gray-50 p-4 text-sm dark:bg-gray-950">
            <div class="max-w-[85%] self-start rounded-lg bg-white p-3 text-gray-800 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700">
                Hi! 👋 Ask me anything about registration, passwords, payments or the API.
            </div>
        </div>

        <form id="chat-form" class="flex gap-2 border-t border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
            <input id="chat-input" type="text" maxlength="500" placeholder="Type your question…"
                class="flex-1 rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:placeholder-gray-500">
            <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Send</button>
        </form>
    </div>
</div>

<script>
    (function () {
        const widget = document.getElementById('chat-widget');
        const toggle = document.getElementById('chat-toggle');
        const panel = document.getElementById('chat-panel');
        const close = document.getElementById('chat-close');
        const form = document.getElementById('chat-form');
        const input = document.getElementById('chat-input');
        const messages = document.getElementById('chat-messages');

        const setOpen = (open) => {
            panel.classList.toggle('hidden', !open);
            panel.classList.toggle('flex', open);
            if (open) input.focus();
        };

        toggle.addEventListener('click', () => setOpen(panel.classList.contains('hidden')));

        close.addEventListener('click', () => {
            setOpen(false);
            toggle.classList.remove('hidden');
        });

        const append = (text, fromUser) => {
            const bubble = document.createElement('div');
            bubble.className = 'max-w-[85%] rounded-lg p-3 shadow-sm ring-1 ' + (
                fromUser
                    ? 'self-end bg-indigo-600 text-white ring-indigo-500'
                    : 'self-start bg-white text-gray-800 ring-gray-200 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700'
            );
            bubble.textContent = text;
            messages.appendChild(bubble);
            messages.scrollTop = messages.scrollHeight;
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            const question = input.value.trim();
            if (question === '') return;

            append(question, true);
            input.value = '';

            const thinking = document.createElement('div');
            thinking.className = 'max-w-[85%] self-start rounded-lg bg-white p-3 text-gray-400 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-500 dark:ring-gray-700';
            thinking.textContent = 'Thinking…';
            messages.appendChild(thinking);
            messages.scrollTop = messages.scrollHeight;

            try {
                const response = await fetch('{{ route('chat.message') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ message: question }),
                });

                const data = await response.json();
                thinking.remove();
                append(data.reply ?? 'Sorry, something went wrong. Please try again.', false);
            } catch (e) {
                thinking.remove();
                append('Sorry, something went wrong. Please try again.', false);
            }
        });
    })();
</script>
