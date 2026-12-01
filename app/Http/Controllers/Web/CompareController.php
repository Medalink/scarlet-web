<?php

namespace App\Http\Controllers\Web;

use App\Actions\Public\CompareCharacters;
use App\Actions\Public\CompareClasses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CompareRequest;
use App\Support\Compare\Comparison;
use App\Support\PlayerClass;
use App\View\Pages\ComparePage;
use Illuminate\Contracts\View\View;

/** GET /compare: two public characters, or two classes, side by side. Public and the same for every viewer. */
class CompareController extends Controller
{
    public function __invoke(CompareRequest $request, CompareCharacters $characters, CompareClasses $classes): View
    {
        $byClass = $request->byClass();
        $one = $request->name($byClass ? 'class_a' : 'a');
        $two = $request->name($byClass ? 'class_b' : 'b');
        $asked = $one !== '' || $two !== '';
        $comparison = match (true) {
            ! $asked => null,
            $byClass => $classes->handle($one, $two, $request->rulesetSlug(), $request->serverFilter()),
            default => $characters->handle($one, $two),
        };
        abort_if($asked && $comparison === null, 404);

        return view('pages.compare', [
            'comparison' => $comparison,
            'sections' => $comparison instanceof Comparison ? ComparePage::sections($comparison) : [],
            'byClass' => $byClass,
            'one' => $one,
            'two' => $two,
            'classes' => array_map(fn (PlayerClass $class): string => $class->slug(), PlayerClass::cases()),
            'query' => array_filter(['ruleset' => $request->rulesetSlug(), 'server' => $request->query('server')]),
        ]);
    }
}
