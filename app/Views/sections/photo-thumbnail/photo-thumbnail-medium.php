<?php
/* @var $topic array */
$starterPath = \App\Models\MemberModel::profilePath($topic['starter_id'], $topic['starter_profile_seo']);
?>

<?php if ($starterPath !== null) { ?>
<a href="<?php echo esc($starterPath); ?>" title="View Profile" class="ipsUserPhotoLink">
<?php } else { ?>
<span class="ipsUserPhotoLink">
<?php } ?>
<?php if ($topic['pp_thumb_photo']) {
    if (strstr($topic['pp_thumb_photo'], 'http')) { ?>
        <img src="<?php echo $topic['pp_thumb_photo']; ?>" alt="profile picture" class="ipsUserPhoto ipsUserPhoto_medium left" onerror="this.onerror=null;this.src='/public/style_images/master/profile/default_large.png';">
        <?php
    } else { ?>
        <img src="/uploads/<?php echo $topic['pp_thumb_photo']; ?>" alt="profile picture" class="ipsUserPhoto ipsUserPhoto_medium left" onerror="this.onerror=null;this.src='/public/style_images/master/profile/default_large.png';">
        <?php
    }
} else { ?>
    <img src="<?php echo esc(gravatar_url($topic['gravatar_hash'])); ?>" alt="profile picture" class="ipsUserPhoto ipsUserPhoto_medium left" onerror="this.onerror=null;this.src='/public/style_images/master/profile/default_large.png';">
<?php } ?>
<?php echo $starterPath !== null ? '</a>' : '</span>'; ?>
