<?php
declare(strict_types=1);
return ['platforms'=>['wordpress'=>[
    'content_types'=>['page'=>['native_type'=>'page']],
    'fields'=>['page'=>['title'=>['native_name'=>'post_title'],'content'=>['native_name'=>'post_content']]],
    'relationships'=>['page.parent'=>['native_relation'=>'hierarchical']],
]]];
