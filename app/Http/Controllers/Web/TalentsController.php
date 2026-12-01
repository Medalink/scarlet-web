<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\LegacyTreeRoi;
use App\Actions\Public\ListRulesets;
use App\Actions\Public\ResolveScope;
use App\Actions\Public\SpecReality;
use App\Actions\Public\TalentSpec;
use App\Actions\Public\TalentSpecs;
use App\Actions\Public\TalentSplits;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\ScopeRequest;
use App\Http\Requests\Web\TalentSpecRequest;
use App\Support\LevelBracket;
use App\View\Pages\Filters;
use App\View\Pages\LegacyTreePage;
use App\View\Pages\SpecRealityPage;
use App\View\Pages\TalentSpecPage;
use Illuminate\Contracts\View\View;

/** The talent pages: every spec with its characters at /talents, what each spec's characters did at /talents/specs, what the Legacy tree nodes are worth at /talents/legacy, one spec at /talents/{class}/{spec}. All are public. */
class TalentsController extends Controller
{
    public function index(ScopeRequest $request, ResolveScope $scopes, TalentSpecs $specs, TalentSplits $splits, ListRulesets $rulesets): View
    {
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($scope === null, 404);

        return view('pages.talents', [
            'd' => TalentSpecPage::index($specs->handle($scope), $splits->handle($scope)),
            'filters' => Filters::onPage($scope, $rulesets->handle(), '/talents'),
            'reality' => TalentSpecPage::link(SpecRealityPage::PATH, $scope),
            'legacy' => TalentSpecPage::link(LegacyTreePage::PATH, $scope),
        ]);
    }

    public function specs(TalentSpecRequest $request, ResolveScope $scopes, SpecReality $reality, ListRulesets $rulesets): View
    {
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($scope === null, 404);
        $bracket = $request->bracket();

        return view('pages.talent-specs', [
            'd' => SpecRealityPage::data($reality->handle($scope, $bracket), $bracket, $scope),
            'filters' => Filters::onPage($scope, $rulesets->handle(), SpecRealityPage::PATH, $bracket === LevelBracket::All ? [] : ['level' => $bracket->value]),
        ]);
    }

    public function legacy(ScopeRequest $request, ResolveScope $scopes, LegacyTreeRoi $roi, ListRulesets $rulesets): View
    {
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($scope === null, 404);

        return view('pages.legacy-tree', [
            'd' => LegacyTreePage::data($roi->handle($scope)),
            'filters' => Filters::onPage($scope, $rulesets->handle(), LegacyTreePage::PATH),
        ]);
    }

    public function show(TalentSpecRequest $request, ResolveScope $scopes, TalentSpec $spec, ListRulesets $rulesets, string $class, string $name): View
    {
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        abort_if($scope === null, 404);
        $answer = $spec->handle($class, $name, $scope, $request->bracket());
        abort_if($answer === null, 404);

        $path = '/talents/'.$class.'/'.$name;
        $keep = $request->bracket()->value === 'all' ? [] : ['level' => $request->bracket()->value];

        return view('pages.talent-spec', [
            'd' => TalentSpecPage::data($answer, $path, $scope),
            'filters' => Filters::onPage($scope, $rulesets->handle(), $path, $keep),
        ]);
    }
}
