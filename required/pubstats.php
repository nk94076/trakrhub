<?php
/** Publisher-side helpers. */
/** Campaigns a publisher may see: their own tenant's, plus any they were explicitly given access to. */
function pub_scope_sql(array $me): string
{
    return '(c.user_id IN (SELECT id FROM users WHERE tenant_id = ' . my_tenant_id($me) . ')'
         . " OR EXISTS (SELECT 1 FROM campaign_access ca WHERE ca.campaign_id = c.id AND ca.pub_id = " . (int) $me['id'] . " AND ca.status = 'approved'))";
}
function pub_campaign_state(array $c, ?string $access): string
{
    if (($c['visibility'] ?? 'public') === 'public') return 'run';
    if ($access === 'approved') return 'run';
    if ($access === 'pending') return 'pending';
    if ($access === 'rejected') return 'rejected';
    return ($c['visibility'] ?? '') === 'permission' ? 'request' : 'hidden';
}
function pub_link(array $c, int $pub): string
{
    return tracker_base_url() . '/click.php?offer_id=' . (int) $c['id'] . '&aff_id=' . (int) $c['user_id'] . '&pub_id=' . $pub . '&p1={your_click_id}&source={sub_id}';
}
function pub_gads_template(array $c, int $pub): string
{
    return tracker_base_url() . '/click.php?offer_id=' . (int) $c['id'] . '&aff_id=' . (int) $c['user_id'] . '&pub_id=' . $pub
         . '&sub1={gclid}&force_transparent=true&redirection_url={lpurl}';
}
