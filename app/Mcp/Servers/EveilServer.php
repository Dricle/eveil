<?php

namespace App\Mcp\Servers;

use App\Ai\Tools\Toolbelt;
use App\Mcp\Methods\CallProjectTool;
use App\Mcp\Tools\AddContacts;
use App\Mcp\Tools\AiTool;
use App\Mcp\Tools\CreateProject;
use App\Mcp\Tools\EnrolCampaignLeads;
use App\Mcp\Tools\EnrolContacts;
use App\Mcp\Tools\GetCampaignSending;
use App\Mcp\Tools\ListCampaignLeads;
use App\Mcp\Tools\ListContacts;
use App\Mcp\Tools\ListProjects;
use App\Mcp\Tools\RemoveCampaignLeads;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Eveil over MCP, at `/mcp` (`routes/ai.php`). A token reaches an
 * organization's projects, and each call names one: `CallProjectTool` sets it
 * before the tool runs, then the `BelongsToProject` scope does the rest.
 *
 * The whole `Toolbelt` (`AiTool`), so an assistant can do what Evie can,
 * plus what only an integration needs: finding the projects, paging
 * through every contact or campaign member, adding contacts, enrolling or
 * taking people out, and seeing why a campaign is not sending.
 */
#[Name('Eveil')]
#[Version('1.0.0')]
#[Instructions('Eveil finds companies that fit a target profile, finds the people to write to, and runs email campaigns, for one or more projects (products or businesses). Call list-projects first: every other tool takes a project slug as `project`. No project yet? create-project takes the product\'s website and starts reading it. Read a project\'s companies, contacts and campaigns, add contacts, add newly found or hand-picked people to a running campaign, take people out of one, see why a campaign is not sending, or ask for a social post.')]
class EveilServer extends Server
{
    /**
     * The whole toolbelt in one `tools/list` page: clients that never ask
     * for the next page would otherwise see a third of it.
     */
    public int $defaultPaginationLength = 100;

    public int $maxPaginationLength = 100;

    protected array $tools = [
        ListProjects::class,
        CreateProject::class,
        ListContacts::class,
        AddContacts::class,
        ListCampaignLeads::class,
        EnrolCampaignLeads::class,
        EnrolContacts::class,
        RemoveCampaignLeads::class,
        GetCampaignSending::class,
    ];

    protected function boot(): void
    {
        $this->addMethod('tools/call', CallProjectTool::class);

        foreach (Toolbelt::byName() as $name => $tool) {
            $this->tools[] = new AiTool($name, $tool);
        }
    }
}
