{{-- The member app's five tabs (prototype tabbar). `current`: the key of this screen. --}}
<x-ui.tab-bar :items="\Modules\Members\Support\MemberTabs::items()" :current="$current" />
