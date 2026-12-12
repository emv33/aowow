<?php

namespace Aowow;

if (!defined('AOWOW_REVISION'))
    die('illegal access');


/*
 * Browser over `spellshapeshiftform.dbc` - see ShapeshiftForm for the table's story.
 *
 * A spell page could only name the forms a spell asks for, as plain text. This lists every form
 * once, with what the core does with it, how many spells enter it and how many name it in their
 * Stances / StancesNot masks; each row leads on to the form's own page (?form).
 */
class FormsBaseResponse extends TemplateResponse implements ICache
{
    use TrListPage, TrCache;

    protected  int    $type              = -19;    // no Type:: entry - no DBTypeList backs this ad hoc table read; shared sentinel with FormBaseResponse
    protected  int    $cacheType         = CACHE_TYPE_LIST_PAGE;
    protected  string $template          = 'forms';
    protected  string $pageName          = 'forms';
    protected  int    $requiredViewGroup = U_GROUP_STAFF;

    protected ?int    $activeTab         = parent::TAB_DATABASE;
    protected  array  $breadcrumb        = [0, 124];

    protected function generate() : void
    {
        $this->h1 = Util::ucFirst(Lang::form('title'));


        /**************/
        /* Page Title */
        /**************/

        array_unshift($this->title, $this->h1);


        /****************/
        /* Main Content */
        /****************/

        $this->redButtons[BUTTON_WOWHEAD] = false;

        $this->lvTabs = new Tabs(['parent' => "\$\$WH.ge('tabs-generic')"]);
        $this->lvTabs->addListviewTab(new Listview(['data' => $this->buildListviewData(), 'id' => 'form', 'name' => $this->h1], 'form', 'form'));

        parent::generate();
    }

    private function buildListviewData() : array
    {
        if (!($forms = ShapeshiftForm::getRows()))
            return [];

        $counts = $this->countSpells();

        $data   = [];
        $single = [];                                       // spells named outright, for the columns holding exactly one
        foreach ($forms as $id => $f)
        {
            $c = $counts[$id] ?? [];

            $row = array(
                'id'          => $id,
                'name'        => $f['name'],
                'stance'      => ShapeshiftForm::isStance($f) ? 1 : 0,
                'attackTime'  => (int)$f['combatRoundTime']
            );

            // [count, the spell's id if there is exactly one]
            $lists = ['abilities' => ShapeshiftForm::presetSpells($f)];
            foreach (['appliedBy', 'requires', 'alsoUsable', 'passives', 'notUsable'] as $k)
                $lists[$k] = array_keys($c[$k] ?? []);

            foreach ($lists as $k => $ids)
            {
                $row[$k] = [count($ids), count($ids) == 1 ? $ids[0] : 0];
                if (count($ids) == 1)
                    $single[$ids[0]] = $ids[0];
            }

            if ($f['flags'] & ShapeshiftForm::FLAG_ONLY_FORM_SPELLS)
                $row['onlyFormSpells'] = 1;

            if (($pt = ShapeshiftForm::powerType($id)) !== null)
                $row['power'] = Lang::spell('powerTypes', $pt);

            if ($f['creatureType'] > 0 && ($ct = Lang::game('ct', (int)$f['creatureType'])))
                $row['creatureType'] = $ct;

            if (!empty($c['classes']))
                $row['reqclass'] = $c['classes'];

            if (!empty($c['icon']))
                $row['icon'] = $c['icon'];

            $data[] = $row;
        }

        if ($single && !($spells = new SpellList(array(['id', array_values($single)])))->error)
            $this->extendGlobalData($spells->getJSGlobals(GLOBALINFO_SELF));

        return $data;
    }

    /**
     * one pass over every spell that enters a form or names one in Stances / StancesNot
     *
     * @return array formId => ['appliedBy' | 'requires' | 'alsoUsable' | 'passives' | 'notUsable' => [spellId => 1], 'classes' => mask, 'icon' => str]
     */
    private function countSpells() : array
    {
        $rows = DB::Aowow()->selectAssoc(
           'SELECT    s.`id`, s.`typeCat`, s.`reqClassMask`, s.`stanceMask`, s.`stanceMaskNot`, s.`attributes0`, s.`attributes2`,
                      s.`effect1AuraId`, s.`effect1MiscValue`, s.`effect2AuraId`, s.`effect2MiscValue`, s.`effect3AuraId`, s.`effect3MiscValue`,
                      ic.`name` AS "icon"
            FROM      ::spell s
            LEFT JOIN ::icons ic ON ic.`id` = s.`iconId`
            WHERE     s.`stanceMask` <> 0 OR s.`stanceMaskNot` <> 0 OR s.`effect1AuraId` = %i OR s.`effect2AuraId` = %i OR s.`effect3AuraId` = %i
            ORDER BY  s.`id` ASC',
            ShapeshiftForm::AURA_ID, ShapeshiftForm::AURA_ID, ShapeshiftForm::AURA_ID
        ) ?: [];

        $counts = [];
        $best   = [];                                       // formId => rank of the spell the icon was taken from
        foreach ($rows as $r)
        {
            for ($i = 1; $i <= 3; $i++)
            {
                if ($r['effect'.$i.'AuraId'] != ShapeshiftForm::AURA_ID)
                    continue;

                $form = (int)$r['effect'.$i.'MiscValue'];
                $counts[$form]['appliedBy'][$r['id']] = 1;

                // what a player learns as a class ability or talent says which classes have the form
                $isClass = in_array($r['typeCat'], [7, -2]);
                if ($isClass)
                    $counts[$form]['classes'] = ($counts[$form]['classes'] ?? 0) | ($r['reqClassMask'] & ChrClass::MASK_ALL);

                // icon: the first class spell entering the form, else the first spell at all
                $rank = $isClass ? 0 : 1;
                if ($r['icon'] && (!isset($best[$form]) || $rank < $best[$form]))
                {
                    $best[$form] = $rank;
                    $counts[$form]['icon'] = $r['icon'];
                }
            }

            $passive = $r['attributes0'] & (SPELL_ATTR0_PASSIVE | SPELL_ATTR0_HIDDEN_CLIENTSIDE);
            $outside = $r['attributes2'] & SPELL_ATTR2_NOT_NEED_SHAPESHIFT;

            for ($form = 1; $form <= ShapeshiftForm::MAX_FORM; $form++)
            {
                $bit = ShapeshiftForm::stanceBit($form);

                if ($r['stanceMask'] & $bit)
                {
                    $key = $passive ? 'passives' : ($outside ? 'alsoUsable' : 'requires');
                    $counts[$form][$key][$r['id']] = 1;
                }

                if ($r['stanceMaskNot'] & $bit)
                    $counts[$form]['notUsable'][$r['id']] = 1;
            }
        }

        return $counts;
    }

    protected function generateMetadata(bool $useArticle = true) : void
    {
        $this->metaTags[] = ['property' => 'og:title', 'content' => $this->h1];
        $this->metaTags[] = ['property' => 'og:type',  'content' => 'website'];

        array_unshift($this->metaTags, ['name' => 'keywords', 'content' => [$this->h1, ...Lang::meta('tags', 'generic')]]);

        $this->buildBasicMetadata(Lang::meta('description', 'genList', [$this->h1]));

        $this->buildLdJson();
    }
}

?>
