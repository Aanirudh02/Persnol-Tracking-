        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Sleep & wake reminders</h2>
                <p class="text-sm text-slate-500 mt-1">Morning (default 7:00–9:00): ask last night's sleep + wake time. Night (default 8:50–10:00 PM): sleep reminder.</p>
            </div>
            <form action="{{ route('settings.system') }}" method="POST" class="p-6 grid grid-cols-2 gap-4 text-sm">
                @csrf
                @php $flat = ($settings ?? collect())->flatten(1)->keyBy('key'); @endphp
                <div>
                    <label class="font-semibold text-slate-700">Morning start</label>
                    <input type="time" name="morning_prompt_start" value="{{ $flat['morning_prompt_start']->value ?? '07:00' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="font-semibold text-slate-700">Morning end</label>
                    <input type="time" name="morning_prompt_end" value="{{ $flat['morning_prompt_end']->value ?? '09:00' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="font-semibold text-slate-700">Night start</label>
                    <input type="time" name="night_prompt_start" value="{{ $flat['night_prompt_start']->value ?? '20:50' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="font-semibold text-slate-700">Night end</label>
                    <input type="time" name="night_prompt_end" value="{{ $flat['night_prompt_end']->value ?? '22:00' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <button class="col-span-2 py-2.5 rounded-xl bg-slate-900 text-white font-semibold">Save reminder windows</button>
            </form>
        </div>
