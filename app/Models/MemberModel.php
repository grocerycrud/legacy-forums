<?php

namespace App\Models;

use CodeIgniter\Model;

class MemberModel extends Model
{
    protected $table = 'fm_members';
    protected $primaryKey = 'member_id';
    protected $returnType = 'array';

    /**
     * Only the columns the profile page shows. fm_members also holds e-mail
     * addresses, IP addresses and password hashes, which must never be read
     * into a page.
     */
    const PUBLIC_COLUMNS = 'fm_members.member_id, fm_members.members_display_name, fm_members.members_seo_name,
        fm_members.member_group_id, fm_members.joined, fm_members.posts, fm_members.title,
        fm_members.last_activity, fm_members.members_profile_views,
        fm_members.bday_day, fm_members.bday_month, fm_members.bday_year,
        fm_groups.g_title,
        fm_profile_portal.pp_main_photo, fm_profile_portal.pp_thumb_photo, fm_profile_portal.pp_about_me,
        MD5(LOWER(TRIM(IF(fm_profile_portal.pp_gravatar <> \'\', fm_profile_portal.pp_gravatar, fm_members.email)))) AS gravatar_hash';

    /**
     * A column for queries that show a member's picture: the hash IPB used
     * for the member's Gravatar, which it showed when the member had no photo
     * of their own. Only the hash leaves the database, never the address.
     * IPB hashed the Gravatar address the member gave, or else their e-mail.
     */
    public static function gravatarHashColumn($memberIdColumn)
    {
        return "(SELECT MD5(LOWER(TRIM(IF(fm_profile_portal.pp_gravatar <> '', fm_profile_portal.pp_gravatar, gm.email))))
            FROM fm_members gm WHERE gm.member_id = " . $memberIdColumn . ") AS gravatar_hash";
    }

    /**
     * A member gets a profile page only if they wrote at least one post that
     * is still in the archive. Accounts that never posted give null (a 404).
     */
    public function getMemberById($memberId)
    {
        $memberId = (int)$memberId;

        if ($memberId < 1 || !$this->_hasPosts($memberId)) {
            return null;
        }

        $member = $this->db->table('fm_members')
            ->select(self::PUBLIC_COLUMNS)
            ->join('fm_groups', 'fm_groups.g_id = fm_members.member_group_id', 'left')
            ->join('fm_profile_portal', 'fm_profile_portal.pp_member_id = fm_members.member_id', 'left')
            ->where('fm_members.member_id', $memberId)
            ->get()
            ->getRowArray();

        if ($member === null) {
            return null;
        }

        $member['display_name'] = self::displayName($member['members_display_name'], $member['members_seo_name']);
        $member['about_me'] = self::aboutMeText((string)$member['pp_about_me']);
        $member['photo_url'] = self::photoUrl($member['pp_main_photo'], $member['gravatar_hash'], 150);

        return $member;
    }

    private function _hasPosts($memberId)
    {
        return $this->db->table('fm_posts')
            ->select('pid')
            ->where('author_id', $memberId)
            ->limit(1)
            ->get()
            ->getRow() !== null;
    }

    /**
     * The topics the member started, newest first, with the name of the forum
     * each one is in.
     */
    public function getTopicsStartedBy($memberId)
    {
        return $this->db->table('fm_topics')
            ->select('fm_topics.tid, fm_topics.title, fm_topics.title_seo, fm_topics.start_date, fm_topics.posts,
                fm_topics.views, fm_topics.forum_id, fm_forums.name AS forum_name, fm_forums.name_seo AS forum_name_seo')
            ->join('fm_forums', 'fm_forums.id = fm_topics.forum_id')
            ->where('fm_topics.starter_id', (int)$memberId)
            ->orderBy('fm_topics.start_date', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * Every member with at least one post, for the sitemap.
     */
    public function getAllWithPosts()
    {
        return $this->db->table('fm_members')
            ->select('member_id, members_seo_name')
            ->where('member_id IN (SELECT DISTINCT author_id FROM fm_posts WHERE author_id > 0)', null, false)
            ->orderBy('member_id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Some members signed up with their e-mail address as their name. Show
     * their SEO name instead, so the address is not printed on the page.
     */
    public static function displayName($displayName, $seoName)
    {
        return strpos((string)$displayName, '@') === false ? (string)$displayName : (string)$seoName;
    }

    /**
     * The path of a member's profile page, or null when the stored SEO name
     * would not match our route (empty or percent-encoded), so we don't link
     * to a page that cannot load.
     */
    public static function profilePath($memberId, $seoName)
    {
        $memberId = (int)$memberId;
        $seoName = (string)$seoName;

        if ($memberId < 1 || !preg_match('/^[0-9a-z-]+$/', $seoName)) {
            return null;
        }

        return '/user/' . $memberId . '-' . $seoName;
    }

    /**
     * The URL of a stored photo: an absolute URL (Gravatar, Facebook) as it
     * is, an uploaded one under /uploads/, or, with no photo, the member's
     * Gravatar like IPB showed it.
     */
    public static function photoUrl($photo, $gravatarHash = null, $size = 100)
    {
        $photo = (string)$photo;

        if ($photo === '') {
            return gravatar_url($gravatarHash, $size);
        }

        if (preg_match('~^https?://~i', $photo)) {
            return $photo;
        }

        // Photos imported from Facebook were stored with Facebook's query
        // string after the file name (photo-1.jpg?oh=...). The file on disk
        // has no query string, so keep it apart and only encode the path.
        $parts = explode('?', $photo, 2);
        $url = '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $parts[0])));

        return isset($parts[1]) ? $url . '?' . $parts[1] : $url;
    }

    /**
     * The "About Me" text as safe HTML, with every link, URL, domain name and
     * e-mail address taken out: many of these were written by spammers to get
     * a link. Formatting is dropped too, only the line breaks are kept.
     * Returns '' when nothing is left.
     */
    public static function aboutMeText($text)
    {
        // Keep the text of a link but not its target.
        $text = preg_replace('~\[url(?:=[^\]]*)?\](.*?)\[/url\]~is', '$1', $text);
        $text = preg_replace('~\[email(?:=[^\]]*)?\](.*?)\[/email\]~is', ' ', $text);
        $text = preg_replace('~<a\b[^>]*>(.*?)</a>~is', '$1', $text);

        // Line breaks become new lines; every other tag and BBCode goes.
        $text = preg_replace('~<br\s*/?>|</p>|</div>~i', "\n", $text);
        $text = strip_tags(preg_replace('~<[^>]*>~', ' ', $text));
        $text = preg_replace('~\[\*\]|\[/?[a-z]+(?:=[^\]]*)?\]~i', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // E-mail addresses, URLs, and bare domain names such as example.com.
        // The domain pattern is lowercase only, so "ASP.NET" is kept.
        $text = preg_replace('~[\w.+-]+@[\w-]+(?:\.[\w-]+)+~u', ' ', $text);
        $text = preg_replace('~\b(?:https?|ftp)://\S+|\bwww\.\S+~iu', ' ', $text);
        $text = preg_replace(
            '~\b[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|info|biz|io|co|me|tv|us|uk|ru|gr|br|id|in|de|fr|es|it|nl|eu|au|ca|tk|ly|cc)\b(?:/\S*)?~u',
            ' ',
            $text
        );

        $lines = array_map(static function ($line) {
            return trim(preg_replace('~[ \t\x{00A0}]+~u', ' ', $line));
        }, explode("\n", $text));

        $text = trim(preg_replace("~\n{3,}~", "\n\n", implode("\n", $lines)));

        return $text === '' ? '' : nl2br(meta_attr($text), false);
    }
}
