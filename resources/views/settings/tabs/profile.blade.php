        <!-- Profile Section -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    Profile Information
                </h2>
            </div>
            <form action="{{ route('settings.profile') }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label for="name" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Full Name</label>
                        <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Email</label>
                        <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="phone" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Phone Number</label>
                        <input type="text" name="phone" id="phone" value="{{ old('phone', $user->phone) }}" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="timezone" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Timezone</label>
                        <select name="timezone" id="timezone" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition">
                            <option value="Asia/Kolkata" {{ $user->timezone === 'Asia/Kolkata' ? 'selected' : '' }}>Asia/Kolkata (IST)</option>
                            <option value="UTC" {{ $user->timezone === 'UTC' ? 'selected' : '' }}>UTC</option>
                            <option value="America/New_York" {{ $user->timezone === 'America/New_York' ? 'selected' : '' }}>America/New_York (EST)</option>
                            <option value="Europe/London" {{ $user->timezone === 'Europe/London' ? 'selected' : '' }}>Europe/London (GMT)</option>
                        </select>
                    </div>
                    <div>
                        <label for="currency" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Currency</label>
                        <select name="currency" id="currency" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition">
                            <option value="INR" {{ $user->currency === 'INR' ? 'selected' : '' }}>₹ INR</option>
                            <option value="USD" {{ $user->currency === 'USD' ? 'selected' : '' }}>$ USD</option>
                            <option value="EUR" {{ $user->currency === 'EUR' ? 'selected' : '' }}>€ EUR</option>
                            <option value="GBP" {{ $user->currency === 'GBP' ? 'selected' : '' }}>£ GBP</option>
                        </select>
                    </div>
                    <div>
                        <label for="profile_photo" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Profile Photo</label>
                        <input type="file" name="profile_photo" id="profile_photo" accept="image/*" class="w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-950/50 dark:file:text-indigo-300 hover:file:bg-indigo-100 dark:hover:file:bg-indigo-900/50 transition" />
                        @if($user->profile_photo)
                            <div class="mt-3 flex items-center gap-3">
                                <button type="button" onclick="window.openImageModal(@js($user->profilePhotoUrl()), @js($user->name), 'Profile photo')" title="View full photo" class="shrink-0 rounded-full ring-4 ring-indigo-50 transition hover:scale-105 cursor-pointer">
                                    <img src="{{ $user->profilePhotoUrl() }}" alt="Profile Photo" class="w-20 h-20 rounded-full object-cover border border-indigo-200">
                                </button>
                                <span class="text-xs text-slate-500">Current profile photo — tap to view</span>
                            </div>
                        @endif
                        <label class="mt-3 flex items-center gap-2 cursor-pointer select-none">
                            <input type="hidden" name="use_photo_as_logo" value="0">
                            <input type="checkbox" name="use_photo_as_logo" value="1" @checked(old('use_photo_as_logo', data_get($user->preferences, 'use_photo_as_logo', false))) class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-xs font-medium text-slate-700 dark:text-slate-300">Use profile photo as app logo (phone home-screen icon)</span>
                        </label>
                        <div class="mt-3">
                            <label for="app_logo" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Separate app logo (used when the option above is off)</label>
                            <input type="file" name="app_logo" id="app_logo" accept="image/*" class="w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 transition" />
                            @if(data_get($user->preferences, 'app_logo'))
                                <div class="mt-2 flex items-center gap-2">
                                    <img src="{{ \App\Services\CloudinaryService::url(data_get($user->preferences, 'app_logo')) }}" alt="App logo" class="w-12 h-12 rounded-xl object-cover border border-slate-200">
                                    <span class="text-xs text-slate-500">Current app logo</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="pt-2">
                    <button type="submit" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-md shadow-indigo-500/20 transition active:scale-95">Save Profile</button>
                </div>
            </form>
        </div>
