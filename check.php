<?php

declare(strict_types=1);

use Studeo\Check\Engine\RuleSet;
use Studeo\Check\Profiles\Cap1Rules;
use Studeo\Check\Profiles\LaravelRules;
use Studeo\Check\Rules\Laravel\ActionShape;
use Studeo\Check\Rules\Laravel\SystemActionUsage;
use Studeo\Content\Support\InputData;
use Studeo\Content\Support\OutputData;
use Studeo\Content\Support\PublicAction;

if (! class_exists(ContentCheckRules::class, false)) {
    final class ContentCheckRules
    {
        public function rules(): RuleSet
        {
            return Cap1Rules::make()->rules()->merge(
                RuleSet::of(
                    ActionShape::options(),
                    SystemActionUsage::options(
                        systemAttribute: PublicAction::class,
                    ),
                ),
                LaravelRules::make(
                    inputBase: InputData::class,
                    outputBase: OutputData::class,
                )->rules(),
            );
        }
    }
}

return ContentCheckRules::class;
