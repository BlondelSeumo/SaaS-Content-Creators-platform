<a href="{{route('posts.get',['post_id'=>$post->id,'username'=>$post->user->username])}}"
   class="profile-compact-post-tile text-white overflow-hidden position-relative {{$compactPostPreview['isLocked'] ? 'profile-compact-post-tile-locked' : ''}}"
   data-postID="{{$post->id}}"
   aria-label="{{__('View post')}}"
   onclick="PostsPaginator.goToPostPageKeepingNav({{$post->id}},{{$post->postPage}},'{{route('posts.get',['post_id'=>$post->id,'username'=>$post->user->username])}}'); return false;">
    <span class="profile-compact-post-media {{$compactPostPreview['backgroundClass']}}">
        @if($compactPostPreview['image'])
            <img src="{{$compactPostPreview['image']}}" draggable="false" alt="">
        @elseif(!$compactPostPreview['isLocked'] && $compactPostPreview['attachmentType'] === 'video')
            <span class="profile-compact-post-placeholder align-items-center text-white d-flex flex-column gap-1 h-100 justify-content-center w-100 profile-compact-post-placeholder-video">
                @include('elements.icon',['icon'=>'play-outline', 'variant'=>'medium'])
                <span class="profile-compact-post-placeholder-label fw-bolder">{{__('No preview')}}</span>
            </span>
        @else
            <span class="profile-compact-post-placeholder-icon">
                @include('elements.icon',['icon'=>$compactPostPreview['icon'], 'variant'=>'medium'])
            </span>
        @endif
    </span>

    <span class="profile-compact-post-overlay align-items-start d-flex gap-1 justify-content-end p-2 pe-none">
        @if($compactPostPreview['isLocked'] || ($compactPostPreview['image'] && in_array($compactPostPreview['attachmentType'], ['video', 'audio', 'document'])))
            <span class="profile-compact-post-overlay-icon rounded-pill text-white">
                @include('elements.icon',['icon'=>$compactPostPreview['icon'], 'variant'=>'small'])
            </span>
        @endif
        @if($compactPostPreview['isMultiple'])
            <span class="profile-compact-post-overlay-icon rounded-pill text-white">
                @include('elements.icon',['icon'=>'images', 'variant'=>'small'])
            </span>
        @endif
    </span>
</a>
