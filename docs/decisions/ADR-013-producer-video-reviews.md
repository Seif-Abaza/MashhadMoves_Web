# ADR-013: Producer-side reviews for a selected video

- Status: Accepted
- Date: 2026-11-29

## Context

The producer content list had play, release and delete buttons, but no way to
see what users said about a video. The admin reviews screen
(`admin/reviews`) shows rating, review text, user and date, but it is global
and has no producer scoping.

## Decision

- Add `GET producer/reviews/{video_id}/{type_id}` (`producer.reviews.index`)
  inside the existing `authproducer` group.
- `Producer\ReviewController::index()` scopes the video with
  `producer_id = Producer_Data()->id` and uses `firstOrFail()`, so a producer
  gets 404 for another producer's video.
- Reviews are eager-loaded with their user; user label, 120-character excerpt
  and formatted date are resolved in the controller, so the Blade view does no
  querying and only escapes output.
- Replace the commented-out edit button in
  `Producer\VideoController::index()`'s action column with a star link to the
  reviews page.

## Consequences

- Producers can inspect user, rating, review and date for their own content.
- Admin approve/reject/delete actions remain admin-only; the producer page is
  read-only.
- The reviews query matches `video_type=1` or channel/kids video types with
  `sub_video_type=1`, matching `Api\HomeController::add_review()`'s storage
  convention.
