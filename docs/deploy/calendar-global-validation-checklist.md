# Calendar Global validation checklist

Last reviewed: 2026-04-28

This checklist captures the operational validation for Calendar Global after the recent refactors:

- Microsoft Graph remains the source of truth for `source_system=calendar_global`.
- `calendar_global_event` is not a valid event type.
- Calendar Global events use functional event types such as `personal_event`.
- `event_links.provider_event_id` is the official Microsoft Graph event id.
- Event responses expose per-event `publication` status.
- Range/incremental sync, rehydration, DELETE force semantics, and Graph actions are validated without calling real Graph in automated tests.

## Automated validation

| # | Flow | Expected result | Automated coverage |
|---|------|-----------------|--------------------|
| 1 | Create a valid Calendar Global event | Event is persisted as `source_system=calendar_global`, `event_type=personal_event` | `CalendarGlobalCharacterizationTest::test_calendar_global_can_create_event_and_project_read_model_and_sync_job` |
| 2 | Read publication before worker processing | `publication.status=pending` and Graph create job is visible | `CalendarGlobalCharacterizationTest::test_calendar_global_pending_graph_job_is_exposed_as_event_publication_status` |
| 3 | Process Graph create job | Job completes without calling real Graph in tests | `GraphEventLinkSafetyTest::test_calendar_global_create_creates_event_link_and_preserves_business_external_reference` |
| 4 | Read publication after create job | `publication.status=linked` and `provider_event_id` is populated from `event_links` | `CalendarGlobalCharacterizationTest::test_calendar_global_can_get_event_detail_with_publication` |
| 5 | Confirm official Graph id | `event_links.provider_event_id` is preserved and projected to read model | `GraphEventLinkSafetyTest::test_calendar_global_create_creates_event_link_and_preserves_business_external_reference` |
| 6 | Update Calendar Global event | Update job is created and existing Graph link is preserved | `CalendarGlobalCharacterizationTest::test_calendar_global_can_update_event_and_preserve_existing_graph_link` |
| 7 | Process Graph update job | Uses Graph update, not create; link becomes `updated` | `GraphEventLinkSafetyTest::test_calendar_global_update_with_existing_event_link_uses_graph_update_not_create` |
| 8 | Invalid timezone/publication failure | Graph permanent failure is exposed per event as `publication.status=failed` with sanitized error | `CalendarGlobalCharacterizationTest::test_calendar_global_failed_graph_job_without_link_is_exposed_as_event_publication_status` |
| 9 | Range sync request | Creates `sync_range_account` job and audit log | `CalendarGlobalCharacterizationTest::test_calendar_global_can_request_range_sync_for_account` |
| 10 | Incremental sync | Delta uses Graph as source of truth and preserves links | `GraphEventLinkSafetyTest::test_graph_delta_with_existing_event_link_updates_linked_canonical_event` |
| 11 | Event created directly in Outlook | New local event is imported as `source_system=microsoft_graph` | `GraphEventLinkSafetyTest::test_graph_delta_without_link_imports_outlook_created_event_with_complete_payload` |
| 12 | Calendar Global event changed in Outlook | Linked Calendar Global event is updated locally from Graph delta | `GraphEventLinkSafetyTest::test_graph_delta_with_existing_event_link_updates_linked_canonical_event` |
| 13 | Incomplete imported event rehydration | Command can dry-run and apply repair while preserving `event_links` | `GraphEventLinkSafetyTest::test_rehydrate_incomplete_events_dry_run_does_not_change_database` and `test_rehydrate_incomplete_events_apply_updates_event_and_read_model_without_duplicate_links` |
| 14 | DELETE with attendees and organizer | Requires `force_delete=true`; message points to `/cancel` or force delete | `CalendarGlobalCharacterizationTest::test_calendar_global_delete_rejects_organizer_event_with_attendees_without_force_and_points_to_cancel` |
| 15 | DELETE with explicit force | Direct deletion is allowed and Graph delete job is created | `CalendarGlobalCharacterizationTest::test_calendar_global_delete_allows_organizer_event_with_attendees_when_force_delete_is_true` |
| 16 | Cancel action | Requires `source_system=calendar_global`, active Graph link, and organizer | `CalendarGlobalCharacterizationTest::test_calendar_global_can_request_cancel_for_organizer_event` and `test_calendar_global_cancel_rejects_non_organizer_event` |
| 17 | Respond action | Requires `source_system=calendar_global` and active Graph link | `CalendarGlobalCharacterizationTest::test_calendar_global_can_request_rsvp_for_linked_event` |
| 18 | Forward action | Requires `source_system=calendar_global` and active Graph link | `CalendarGlobalCharacterizationTest::test_calendar_global_can_request_forward_for_linked_event` |
| 19 | Home Office regression | Home Office create/delete behavior remains covered | `CalendarGlobalCharacterizationTest::test_home_office_delete_continues_working` |
| 20 | Blackout regression | Blackout delete behavior remains covered | `CalendarGlobalCharacterizationTest::test_blackout_delete_continues_working` |

## Contract and documentation checks

| Check | Expected result | Status |
|-------|-----------------|--------|
| OpenAPI validates | `npx --yes @apidevtools/swagger-cli validate docs/deploy/openapi.yaml` succeeds | Verified |
| `calendar_global_event` removed from public contract | No docs/OpenAPI/.codex examples use it | Verified by repository text scan; remaining occurrences are intentional tests for legacy rejection/readiness |
| Timezone examples use valid identifier | Examples use `America/Sao_Paulo`; no examples use the space-separated Sao Paulo variant | Verified by repository text scan |
| Event publication schema documented | `EventPublicationStatus` includes pending/processing/linked/updated/failed/retrying/deleted/not_applicable | OpenAPI updated |

## Manual validation against real Microsoft Graph

Automated tests use fakes and must not call Microsoft Graph. Run these only in a local or staging environment with valid Graph credentials:

1. Create a valid Calendar Global event with `timezone=America/Sao_Paulo`.
2. Confirm the create response or `GET /api/events/{id}` returns `publication.status=pending`.
3. Process the queue worker or wait for it to run.
4. Confirm `GET /api/events/{id}` returns `publication.status=linked` and `provider_event_id`.
5. Update the event, process the worker, and confirm the link remains and the read model reflects the update.
6. Create or simulate a Graph failure and confirm `publication.status=failed` with sanitized `error_code` and `error_message`.
7. Request `POST /api/sync/accounts/{calendarAccountId}/range` before opening a calendar range.
8. Run incremental sync and confirm Outlook-created events are imported as `source_system=microsoft_graph`.
9. Run `php artisan graph:rehydrate-incomplete-events --owner-email=<email> --from=<YYYY-MM-DD> --to=<YYYY-MM-DD> --dry-run`, then `--apply` when candidates are expected.
10. Confirm DELETE with participants and organizer requires `force_delete=true`.
11. Confirm `/cancel`, `/respond`, and `/forward` create the expected Graph action jobs.

Useful Docker commands:

```powershell
docker compose exec app php artisan sync:incremental-all
docker compose exec app php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-04-01 --to=2026-04-30 --dry-run
docker compose exec app php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-04-01 --to=2026-04-30 --apply
```

## Known operational risks

- Per-event publication status is derived from `event_links` and JSON payload lookup in `sync_jobs`; if volume grows, consider an indexed relation or materialized publication table.
- The local read APIs remain database/read-model based by design; clients should explicitly call range sync before opening a new calendar interval.
- Real Outlook private/restricted events can still arrive with limited fields. In that case the fallback title remains controlled and should be distinguishable through metadata/rehydration reports.
- `publication.status=failed` exposes sanitized messages only. Raw Graph payloads and credentials must remain in logs/audit with masking, not in event responses.
