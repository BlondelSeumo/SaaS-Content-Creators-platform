@if(!Auth::user()->email_verified_at) @include('elements.resend-verification-email-box') @endif

<form method="POST" action="{{route('my.settings.profile.save',['type'=>'profile'])}}">
    @csrf
    @include('elements.dropzone-dummy-element')
    <div class="mb-4">
        @include('elements.settings.profile-asset-editor', [
            'assetType' => 'cover', 'assetSrc' => Auth::user()->cover,
            'generateLabel' => __('Generate cover'), 'uploadLabel' => __('Upload cover image'), 'removeLabel' => __('Remove cover image'),
        ])
        <div class="container">
            @include('elements.settings.profile-asset-editor', [
                'assetType' => 'avatar', 'assetSrc' => Auth::user()->avatar,
                'generateLabel' => __('Generate avatar'), 'uploadLabel' => __('Upload avatar'), 'removeLabel' => __('Remove avatar'),
            ])
        </div>
    </div>
    <div class="mb-3">
        <label for="username">{{__('Username')}}</label>
        <input class="form-control {{ $errors->has('username') ? 'is-invalid' : '' }}" id="username" name="username" minlength="{{ (int) getSetting('profiles.min_username_length') }}" value="{{ old('username', Auth::user()->username) }}">
        @if($errors->has('username'))
            <span class="invalid-feedback" role="alert">
                <strong>{{$errors->first('username')}}</strong>
            </span>
        @endif

    </div>
    <div class="mb-3">
        <label for="name">{{__('Full name')}}</label>
        <input class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}" id="name" name="name" value="{{ old('name', Auth::user()->name) }}">
        @if($errors->has('name'))
            <span class="invalid-feedback" role="alert">
                <strong>{{$errors->first('name')}}</strong>
            </span>
        @endif
    </div>
    <div class="mb-3">
        <div class="d-flex justify-content-between">
            <label for="bio">
                {{__('Bio')}}
            </label>
            <div>
                @if(getSetting('ai.text_enabled'))
                    <button type="button"
                            class="form-action-link ai-suggest-link"
                            data-ai-type="profile_bio"
                            data-loading-text="{{ __('Generating') }}">
                        {{ __('Suggest text') }}
                    </button>
                @endif
            </div>
        </div>
        <textarea class="form-control {{ $errors->has('bio') ? 'is-invalid' : '' }}" id="bio" name="bio" rows="3" spellcheck="false">{{ old('bio', Auth::user()->bio) }}</textarea>
        @if($errors->has('bio'))
            <span class="invalid-feedback" role="alert">
                <strong>{{$errors->first('bio')}}</strong>
            </span>
        @endif
    </div>
    <div class="mb-3">
        <label for="birthdate">{{__('Birthdate')}}</label>
        <input type="date" class="form-control {{ $errors->has('location') ? 'is-invalid' : '' }}" id="birthdate" name="birthdate"  value="{{ old('birthdate', Auth::user()->birthdate) }}" max="{{$minBirthDate}}">
        @if($errors->has('birthdate'))
            <span class="invalid-feedback" role="alert">
                <strong>{{$errors->first('birthdate')}}</strong>
            </span>
        @endif
    </div>

    {{-- Paired fields stack on phones and sit side by side from md. --}}
    <div class="row">
        <div class="col-12 {{getSetting('profiles.allow_gender_pronouns') ? 'col-md-6' : ''}}">
            <div class="mb-3">
                <label for="gender">{{__('Gender')}}</label>
                <select class="form-select" id="gender" name="gender" >
                    <option value=""></option>
                    @foreach($genders as $gender)
                        <option value="{{$gender->id}}" {{ (string) old('gender', Auth::user()->gender_id) === (string) $gender->id ? 'selected' : '' }}>{{__($gender->gender_name)}}</option>
                    @endforeach
                </select>
                @if($errors->has('gender'))
                    <span class="invalid-feedback" role="alert">
                <strong>{{$errors->first('gender')}}</strong>
            </span>
                @endif
            </div>
        </div>

        @if(getSetting('profiles.allow_gender_pronouns'))
            <div class="col-12 col-md-6">
                <div class="mb-3">
                    <label for="pronoun">{{__('Gender pronoun')}}</label>
                    <input class="form-control {{ $errors->has('pronoun') ? 'is-invalid' : '' }}" id="pronoun" name="pronoun"  value="{{ old('pronoun', Auth::user()->gender_pronoun) }}">
                    @if($errors->has('pronoun'))
                        <span class="invalid-feedback" role="alert">
                        <strong>{{$errors->first('pronoun')}}</strong>
                    </span>
                    @endif
                </div>
            </div>
        @endif

    </div>

    <div class="row">
        <div class="mb-3 col-12 col-md-6">
            <label for="country">{{__('Country')}}</label>
            <select class="form-select" id="country" name="country" >
                <option value=""></option>
                @foreach($countries as $country)
                    <option value="{{$country->id}}" {{ (string) old('country', Auth::user()->country_id) === (string) $country->id ? 'selected' : '' }}>{{__($country->name)}}</option>
                @endforeach
            </select>
            @if($errors->has('country'))
                <span class="invalid-feedback" role="alert">
                    <strong>{{$errors->first('country')}}</strong>
                </span>
            @endif
        </div>

        <div class="mb-3 col-12 col-md-6">
            <label for="location">{{__('Location')}}</label>
            <input class="form-control {{ $errors->has('location') ? 'is-invalid' : '' }}" id="location" name="location"  value="{{ old('location', Auth::user()->location) }}">
            @if($errors->has('location'))
                <span class="invalid-feedback" role="alert">
                    <strong>{{$errors->first('location')}}</strong>
                </span>
            @endif
        </div>
    </div>

    <div class="mb-3">
        <label for="website">{{__('Website URL')}}</label>
        <input type="url" class="form-control {{ $errors->has('website') ? 'is-invalid' : '' }}" id="website" name="website" value="{{ old('website', Auth::user()->website) }}">
        @if($errors->has('website'))
            <span class="invalid-feedback" role="alert">
                <strong>{{$errors->first('website')}}</strong>
            </span>
        @endif
    </div>

    {{-- AI preferences shape text suggestions and generated avatars and covers. --}}
    @if(getSetting('ai.text_enabled') || getSetting('ai.images_enabled'))
        @include('elements.settings.panel', [
            'panelId' => 'profile-ai-options',
            'panelTitle' => __('AI preferences'),
            'panelDescription' => __('Used when AI suggests text or creates your avatar and cover.'),
            'panelOpen' => $profileAiPanelOpen,
            'panelBody' => 'elements.settings.ai-settings',
            'panelClasses' => 'mt-3 mb-3',
        ])
    @endif

    @if(getSetting('profiles.social_links_enabled'))
        @include('elements.settings.panel', [
            'panelId' => 'profile-social-links-options',
            'panelTitle' => __('Social links'),
            'panelDescription' => __('Manage links shown on your public profile.'),
            'panelOpen' => $profileSocialPanelOpen,
            'panelBody' => 'elements.settings.settings-social-network-selector',
            'panelClasses' => 'mt-3 mb-3',
        ])
    @endif

    @if(getSetting('profiles.spotify_enabled'))
        @include('elements.settings.panel', [
            'panelId' => 'profile-spotify-options',
            'panelTitle' => __('Spotify'),
            'panelDescription' => ($spotifyAccount ?? null)
                ? __('Connected to :name.', ['name' => $spotifyAccount->display_name ?: '@'.$spotifyAccount->spotify_id])
                : __('Connect Spotify to show top artists and an anthem.'),
            'panelBody' => 'elements.settings.settings-spotify-inline',
            'panelBodyData' => ['spotifyAccount' => $spotifyAccount ?? null],
            'panelClasses' => 'mt-3 mb-3',
        ])
    @endif

    <div class="d-grid">
        <button class="btn btn-primary mb-0" type="submit">{{__('Save')}}</button>
    </div>
</form>

@if(getSetting('ai.images_enabled'))
    @include('elements.settings.ai-profile-asset-dialog')
@endif
