<ul class="list thin active" id="room_nav_members">
    {autoescape="off"}{$contactsHtml}{/autoescape}
</ul>
<form name="search" onsubmit="return false;">
    <ul class="list thin" id="room_nav_members_search">
        <li class="main">
            <div>
                <input name="keyword" autocomplete="off" oninput="Chat.searchMembers(this.value)" type="text">
            </div>
        </li>
    </ul>
</form>