<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


class MailList extends DBTypeList
{
    public static int    $type      = Type::MAIL;
    public static string $brickFile = 'mail';
    public static string $dataTable = '::mails';

    protected string $queryBase = 'SELECT m.*, m.`id` AS ARRAY_KEY FROM ::mails m';
    protected array  $queryOpts = [];

    public function __construct(array $conditions = [], array $miscData = [])
    {
        parent::__construct($conditions, $miscData);

        if ($this->error)
            return;

        // post processing
        foreach ($this->iterate() as $_id => &$_curTpl)
        {
            $_curTpl['name'] = Util::localizedString($_curTpl, 'subject', true);
            if (!$_curTpl['name'])
            {
                $_curTpl['name'] = sprintf(Lang::mail('untitled'), $_id);
                $_curTpl['subject_loc0'] = $_curTpl['name'];
            }
        }
    }

    public static function getName(int $id) : ?LocString
    {
        if ($n = DB::Aowow()->SelectRow('SELECT `subject_loc0`, `subject_loc2`, `subject_loc3`, `subject_loc4`, `subject_loc6`, `subject_loc8` FROM %n WHERE `id` = %i', self::$dataTable, $id))
            return new LocString($n, 'subject');
        return null;
    }

    // aowow - custom start: the creatures a mail is sent by, as the core picks them
    // (achievement_reward.Sender, mail_level_reward.senderEntry, quest_mail_sender or else the
    // creature the quest is turned in at); a gameobject a quest is turned in at sends its mail
    // too, but is no npc and so not listed
    /** @return array [mailId => [npcId => npcId, ...]] */
    public static function getSenders() : array
    {
        $senders = [];

        foreach (DB::World()->selectAssoc('SELECT IF(`MailTemplateID` > 0, `MailTemplateID`, -`ID`) AS "mail", `Sender` FROM achievement_reward WHERE `Sender` > 0') ?: [] as $r)
            $senders[$r['mail']][$r['Sender']] = (int)$r['Sender'];

        if (DB::World()->selectCell('SHOW TABLES LIKE %s', 'mail_level_reward'))
            foreach (DB::World()->selectAssoc('SELECT `mailTemplateId`, `senderEntry` FROM mail_level_reward WHERE `senderEntry` > 0') ?: [] as $r)
                $senders[$r['mailTemplateId']][$r['senderEntry']] = (int)$r['senderEntry'];

        $questMails = DB::Aowow()->selectCol('SELECT `id` AS ARRAY_KEY, `rewardMailTemplateId` FROM ::quests WHERE `rewardMailTemplateId` > 0') ?: [];
        if (!$questMails)
            return $senders;

        $questSenders = DB::World()->selectCol('SELECT `QuestId` AS ARRAY_KEY, `RewardMailSenderEntry` FROM quest_mail_sender WHERE `RewardMailSenderEntry` > 0 AND `QuestId` IN %in', array_keys($questMails)) ?: [];
        foreach ($questSenders as $questId => $npcId)
            $senders[$questMails[$questId]][$npcId] = (int)$npcId;

        if ($byEnder = array_diff_key($questMails, $questSenders))
            foreach (DB::Aowow()->selectAssoc('SELECT `questId`, `typeId` FROM ::quests_startend WHERE `type` = %i AND `method` & 0x2 AND `questId` IN %in', Type::NPC, array_keys($byEnder)) ?: [] as $r)
                $senders[$byEnder[$r['questId']]][$r['typeId']] = (int)$r['typeId'];

        return $senders;
    }
    // aowow - custom end

    public function getListviewData() : array
    {
        $data = [];

        foreach ($this->iterate() as $__)
        {
            $body = UIText::format($this->getField('text', true));

            $data[$this->id] = array(
                'id'              => $this->id,
                'subject'         => $this->getField('subject', true),
                'body'            => Lang::trimTextClean($body),
                'attachments'     => [$this->getField('attachment')]
            );
        }

        return $data;
    }

    public function getJSGlobals(int $addMask = 0) : array
    {
        $data = [];

        foreach ($this->iterate() as $__)
            if ($a = $this->curTpl['attachment'])
                $data[Type::ITEM][$a] = $a;

        return $data;
    }

    public function renderTooltip() : ?string { return null; }
}

?>
