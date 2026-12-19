<div class="newbb">

    <div class="p-4 mb-4 bg-body-tertiary rounded newbb-header">
        <h3>
            <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/index.php" title="<{$index_title}>" dir="auto">
                <{$index_title}>
            </a>
        </h3>

        <p dir="auto"><{$index_desc}></p>
        <div class="row">

            <div class="newbb-header-icons d-none d-sm-block">
                <{if isset($viewer_level) &&  $viewer_level >= 1}>
                    <div class="col-md-6 mb10">
                        <strong><{$smarty.const._MD_NEWBB_TOPIC}>:</strong>
                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/list.topic.php?status=active#admin" title="<{$smarty.const._MD_NEWBB_TYPE_ADMIN}>" class="btn btn-sm btn-primary">
                            <{$smarty.const._MD_NEWBB_TYPE_ADMIN}>
                        </a>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/list.topic.php?status=pending#admin" title="<{$smarty.const._MD_NEWBB_TYPE_PENDING}>" class="btn btn-sm btn-primary">
                            <{if $wait_new_topic|default:false}><span class="badge text-bg-secondary"><{$wait_new_topic}></span><{/if}> <{$smarty.const._MD_NEWBB_TYPE_PENDING}>
                        </a>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/list.topic.php?status=deleted#admin" title="<{$smarty.const._MD_NEWBB_TYPE_DELETED}>" class="btn btn-sm btn-danger">
                            <{if isset($delete_topic)}><span class="badge text-bg-secondary"><{$delete_topic}></span><{/if}> <{$smarty.const._MD_NEWBB_TYPE_DELETED}>
                        </a>
                    </div>
                <{/if}>

                <div class="<{if $viewer_level >= 1}>col-md-6<{else}>col-md-12<{/if}> text-end"><{include file="db:newbb_index_menu.tpl"}></div>

                <{if $viewer_level >= 1}>
                    <div class="col-md-12">
                        <strong><{$smarty.const._MD_NEWBB_POST2}>:</strong>
                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewpost.php?status=active#admin" title="<{$smarty.const._MD_NEWBB_TYPE_ADMIN}>" class="btn btn-sm btn-primary">
                            <{$smarty.const._MD_NEWBB_TYPE_ADMIN}>
                        </a>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewpost.php?status=pending#admin" title="<{$smarty.const._MD_NEWBB_TYPE_PENDING}>" class="btn btn-sm btn-primary">
                            <{if $wait_new_post|default:false}>(<span style="color:red;"><{$wait_new_post}></span>)<{/if}> <{$smarty.const._MD_NEWBB_TYPE_PENDING}>
                        </a>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewpost.php?status=deleted#admin" title="<{$smarty.const._MD_NEWBB_TYPE_DELETED}>" class="btn btn-sm btn-primary">
                            <{if $delete_post|default:false}>(<span style="color:red;"><{$delete_post}></span>)<{/if}> <{$smarty.const._MD_NEWBB_TYPE_DELETED}>
                        </a>

                        <{if $report_post|default:''}>
                            <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/admin/admin_report.php" title="<{$report_post}>" class="btn btn-sm btn-primary">
                                <{$report_post}>
                            </a>
                        <{/if}>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/moderate.php" title="<{$smarty.const._MD_NEWBB_TYPE_SUSPEND}>"
                           class="btn btn-sm btn-primary">
                            <{$smarty.const._MD_NEWBB_TYPE_SUSPEND}>
                        </a>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/admin/index.php" title="<{$smarty.const._MD_NEWBB_ADMINCP}>"
                           class="btn btn-sm btn-primary">
                            <{$smarty.const._MD_NEWBB_ADMINCP}>
                        </a>
                    </div>
                <{/if}>
            </div><!-- .newbb-header-icons -->
        </div><!-- .newbb-header -->
    </div>

        <div class="accordion newbb-category-list" id="accordion">
            <{foreach item=category from=$categories|default:null}><!-- Forum categories -->
            <div class="card mb10">
                <div class="card-header">
                    <h4 class="mb-0 newbb-forum-title">
                        <{if $category.forums}>
                            <a data-bs-toggle="collapse" href="#<{$category.cat_element_id}>"
                               title="<{$smarty.const.THEME_NEWBB_TOPIC}>">
                                <span class="fa-solid fa-square-plus"></span>
                            </a>
                        <{/if}>
                        <{if $category.cat_image}>
                            <img src="<{$category.cat_image}>" alt="<{$category.cat_title}>">
                        <{/if}>

                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/index.php?cat=<{$category.cat_id}>" title="<{$category.cat_title}>" dir="auto">
                            <{$category.cat_title}>
                        </a>

                        <{if $category.cat_sponsor}>
                            <a href="<{$category.cat_sponsor.link}>" title="<{$smarty.const.THEME_FORUM_SPONSORBY}> <{$category.cat_sponsor.title}>"
                               target="_blank" class="float-end ms-1 btn btn-sm btn-success">
                                <{$category.cat_sponsor.title}>
                            </a>
                        <{/if}>

                        <{if $category.cat_description}>
                            <a href="#forum-desc-<{$category.cat_element_id}>" title="<{$smarty.const.THEME_FORUM_DESCRIPTION}>" data-bs-toggle="modal"
                               data-bs-target="#forum-desc-<{$category.cat_element_id}>" class="btn btn-sm btn-info float-end ms-1">
                                <span class="fa-solid fa-circle-info"></span>
                            </a>
                        <{/if}>
                    </h4>
                    <{if $category.cat_description}>
                        <div class="modal fade" id="forum-desc-<{$category.cat_element_id}>" tabindex="-1" role="dialog" aria-labelledby="category-title-<{$category.cat_element_id}>"
                             aria-hidden="true">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h4 class="modal-title" id="category-title-<{$category.cat_element_id}>" dir="auto"><{$category.cat_title}></h4>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<{$smarty.const._CLOSE|escape:'html'}>"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p dir="auto"><{$category.cat_description}></p>
                                    </div>
                                    <div class="modal-footer">
                                        <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/index.php?cat=<{$category.cat_id}>"
                                           title="<{$smarty.const.THEME_GOTOTHEFORUM}>" class="btn btn-secondary">
                                            <{$smarty.const.THEME_GOTOTHEFORUM}>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <{/if}>
                </div><!-- .panel-heading -->

                <div id="<{$category.cat_element_id}>" data-bs-parent="#accordion" class="collapse <{if $subforum_display == 'expand'}>show<{/if}>">
                    <div class="card-body">
                        <{if $category.forums}>
                            <div class="row d-none d-sm-flex">
                                <{if $subforum_display == "expand"}>
                                    <div class="col-sm-6 col-md-6"><strong><{$smarty.const._MD_NEWBB_FORUM}></strong></div>
                                <{else}>
                                    <div class="col-sm-6 col-md-6"><strong><{$smarty.const._MD_NEWBB_FORUM}></strong></div>
                                <{/if}>
                                <div class="col-sm-1 col-md-1"><strong><{$smarty.const._MD_NEWBB_TOPICS}></strong></div>
                                <div class="col-sm-1 col-md-1"><strong><{$smarty.const._MD_NEWBB_POSTS}></strong></div>
                                <div class="col-sm-4 col-md-4"><strong><{$smarty.const._MD_NEWBB_LASTPOST}></strong></div>
                            </div>
                        <{/if}>
                        <{foreach item=forum from=$category.forums|default:null}>
                        <div class="row newbb-list-foruns mb10">
                            <div class="col-sm-6 col-md-6">
                                <{if !empty($forum.subforum)}>
                                    <div class="<{if $forum.forum_read == 1 }>forum-read<{else}>forum-new2<{/if}> float-start">
                                        <{$forum.forum_folder}>
                                    </div>
                                <{else}>
                                    <div class="<{if $forum.forum_read == 1 }>forum-read<{else}>forum-new2<{/if}> float-start">
                                        <{$forum.forum_folder}>
                                    </div>
                                <{/if}>

                                <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewforum.php?forum=<{$forum.forum_id}>" title="<{$forum.forum_name}>" dir="auto">
                                    <{$forum.forum_name}>
                                </a>

                                <{if isset($rss_enable)}>
                                    <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/rss.php?f=<{$forum.forum_id}>" target="_blank" title="RSS feed"
                                       class="float-end ms-1 btn btn-sm btn-warning">
                                        RSS
                                    </a>
                                <{/if}>
                                <!-- Forum description -->
                                <{if !empty($forum.forum_desc)}>
                                    <button class="btn btn-primary btn-sm float-end" data-bs-toggle="modal" data-bs-target="#forumDesc-<{$forum.forum_id}>"><span
                                                class="fa-solid fa-circle-info"></span></button>
                                    <div class="modal fade" id="forumDesc-<{$forum.forum_id}>" tabindex="-1" role="dialog" aria-labelledby="forum-title-<{$forum.forum_id}>"
                                         aria-hidden="true">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<{$smarty.const._CLOSE|escape:'html'}>"></button>
                                                    <h4 class="modal-title" id="forum-title-<{$forum.forum_id}>"><{$smarty.const.THEME_FORUM_DESC}>: <bdi dir="auto"><{$category.cat_title}></bdi>
                                                        - <bdi dir="auto"><{$forum.forum_name}></bdi></h4>
                                                </div>
                                                <div class="modal-body" dir="auto">
                                                    <{$forum.forum_desc}>
                                                </div>
                                                <div class="modal-footer">
                                                    <{if $forum.forum_moderators}>
                                                        <div class="float-start"><span class="badge text-bg-info"><{$smarty.const._MD_NEWBB_MODERATOR}>: <{$forum.forum_moderators}></span>
                                                        </div>
                                                    <{/if}>
                                                    <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/index.php?cat=<{$category.cat_id}>"
                                                       class="btn btn-secondary"
                                                       title="<{$xoops_url}>/modules/<{$xoops_dirname}>/index.php?cat=<{$category.cat_id}>">
                                                        <{$smarty.const.THEME_GOTOTHEFORUM}>
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <{/if}>
                                <!-- End forum description-->
                            </div>

                            <div class="col-sm-1 col-md-1 text-center d-none d-sm-block">
                                <{if !empty($stats[$forum.forum_id].topic.day)}>
                                    <strong><{$stats[$forum.forum_id].topic.day}></strong>
                                    /
                                <{/if}>
                                <{$forum.forum_topics}>
                            </div>

                            <div class="col-sm-1 col-md-1 text-center d-none d-sm-block">
                                <{if !empty($stats[$forum.forum_id].post.day)}>
                                    <strong><{$stats[$forum.forum_id].post.day}></strong>
                                    /
                                <{/if}>
                                <{$forum.forum_posts}>
                            </div>

                            <div class="col-sm-4">
                                <{if !empty($forum.forum_lastpost_subject)}>
                                    <{$forum.forum_lastpost_time}> <{$smarty.const._MD_NEWBB_BY}> <bdi dir="auto"><{$forum.forum_lastpost_user}></bdi>
                                    <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewtopic.php?post_id=<{$forum.forum_lastpost_id}>">
                                        <bdi dir="auto"><{$forum.forum_lastpost_subject}></bdi>
                                        <{$forum.forum_lastpost_icon}>
                                    </a>
                                <{else}>
                                    <{$smarty.const._MD_NEWBB_NOTOPIC}>
                                <{/if}>

                                <{if !empty($forum.subforum)}>
                                    <{$smarty.const._MD_NEWBB_SUBFORUMS}><{$img_subforum}>
                                    <{foreach item=subforum from=$forum.subforum|default:null}>
                                    [
                                    <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewforum.php?forum=<{$subforum.forum_id}>" dir="auto"><{$subforum.forum_name}></a>
                                    ]
                                <{/foreach}>
                                <{/if}>
                            </div>
                        </div>
                        <{/foreach}>
                    </div><!-- .panel-body -->
                </div><!-- .panel-collapse .collapse -->
            </div><!-- .panel .panel-default -->
            <{/foreach}><!-- End Forum Categories -->
        </div><!-- .panel-group -->

        <div class="row mb10">
            <div class="col-md-12">
                <{$img_forum_new}> = <{$smarty.const._MD_NEWBB_NEWPOSTS}>
                <{$img_forum}> = <{$smarty.const._MD_NEWBB_NONEWPOSTS}>
            </div>
        </div>

        <div class="row">
            <div class="col-md-8 mb10">
                <form class="input-group" action="<{$xoops_url}>/modules/<{$xoops_dirname}>/search.php" method="post" name="search" id="search"
                      role="search">
                    <input name="term" id="term" type="text" class="form-control" placeholder="<{$smarty.const.THEME_NEWBB_SEARCH_FORUM}>">
                    <input type="hidden" name="forum" id="forum" value="all">
                    <input type="hidden" name="sortby" id="sortby" value="p.post_time desc">
                    <input type="hidden" name="searchin" id="searchin" value="both">

                    <button class="btn btn-primary" type="submit" id="submit"><{$smarty.const.THEME_FORUM_SEARCH}></button>
                </form>
            </div>
            <div class="col-md-4">
                <a class="btn btn-primary w-100" href="<{$xoops_url}>/modules/<{$xoops_dirname}>/search.php"><{$smarty.const.THEME_FORUM_ADVSEARCH}></a>
            </div>
        </div>

        <{if !empty($currenttime)}>
            <div class="row">
                <div class="col-lg-12"><h3 class="nompl"><{$online.statistik}> <{$smarty.const._MD_NEWBB_STATS}></h3></div>
                <div class="col-sm-6 col-md-6">
                    <ul class="list-unstyled lw30">
                        <li><{$currenttime}></li>
                        <li><{$lastvisit}></li>

                        <li><{$smarty.const._MD_NEWBB_TOTALTOPICSC}>
                            <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/list.topic.php" title="<{$smarty.const._MD_NEWBB_ALL}>">
                                <{$stats[0].topic.total|default:''}>
                            </a></li>

                        <li><{$smarty.const._MD_NEWBB_TOTALPOSTSC}>
                            <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewpost.php" title="<{$smarty.const._MD_NEWBB_ALLPOSTS}>">
                                <{$stats[0].post.total|default:''}>
                            </a></li>
                        <{if !empty($stats[0].digest.total)}>
                            <li><{$smarty.const._MD_NEWBB_TOTALDIGESTSC}>
                                <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/list.topic.php?status=digest" title="<{$smarty.const._MD_NEWBB_TOTALDIGESTSC}>">
                                    <{$stats[0].digest.total|default:''}>
                                </a></li>
                        <{/if}>

                        <li><a class="btn btn-sm btn-primary" href="<{$xoops_url}>/modules/<{$xoops_dirname}>/viewpost.php?status=new"
                               title="<{$smarty.const._MD_NEWBB_VIEW_NEWPOSTS}>">
                                <{$smarty.const._MD_NEWBB_VIEW_NEWPOSTS}>
                            </a></li>
                    </ul>
                </div>

                <div class="col-sm-6 col-md-6">
                    <ul class="list-unstyled lw30">
                        <{if !empty($userstats)}>
                            <li><{*$userstats.lastvisit*}>
                                <{$userstats.lastpost|default:''}>
                            </li>
                        <{/if}>

                        <li><{$smarty.const._MD_NEWBB_TODAYTOPICSC}> <{$stats[0].topic.day|default:0}></li>
                        <li><{$smarty.const._MD_NEWBB_TODAYPOSTSC}> <{$stats[0].post.day|default:0}></li>

                        <{if !empty($userstats)}>
                            <li><{$userstats.topics|default:''}> | <{$userstats.posts|default:''}></li>
                            <{if !empty($userstats.digests)}>
                                <li><{$userstats.digests|default:''}></li>
                            <{/if}>
                        <{/if}>
                    </ul>
                </div>

            </div>
        <{/if}>

        <{if !empty($online)}>
            <{include file="db:newbb_online.tpl"}>
        <{/if}>

        <a title="NewBB" href="https://xoops.org" class="btn btn-sm btn-success">NewBB Version <{$version}></a>
        <{if !empty($rss_button)}>
            <div class="text-end">
                <a href="<{$xoops_url}>/modules/<{$xoops_dirname}>/rss.php?c=<{$viewcat}>" target="_blank" title="RSS FEED">
                    <{$rss_button}>
                </a>
            </div>
        <{/if}>

        <{include file='db:newbb_notification_select.tpl'}>

    </div><!-- .xoops-newbb -->
