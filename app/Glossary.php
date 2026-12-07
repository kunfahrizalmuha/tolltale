<?php
// The glossary: shared by /learn and the Telegram bot's Learn screen.

class Glossary
{
    public static function words()
    {
        return array(
            array('round-trip', 'Round trip', 'Buying a token and selling it straight back. The money that does not come back is the cost of trading it.'),
            array('toll', 'Toll', 'Tolltale\'s word for that cost: pool fees plus price impact, in dollars or percent. It is a cost you pay even if the price does not move.'),
            array('price-impact', 'Price impact', 'Your own trade moves the price. A large buy in a small pool pushes the price up while you buy, so you pay more on average.'),
            array('slippage', 'Slippage limit', 'How far the price may move between the quote and your trade landing. If it moves further, the swap cancels itself and you only pay the network fee.'),
            array('minimum', 'Minimum received', 'The least you can get if the price moves to your slippage limit. Below that, nothing happens.'),
            array('liquidity', 'Liquidity', 'The money sitting in a pool for others to trade against. More liquidity means larger trades move the price less.'),
            array('pool', 'Pool', 'A smart contract holding two tokens (for example JUP and SOL) that anyone can swap between. Raydium, Orca and Meteora run pools.'),
            array('exit-capacity', 'Exit capacity', 'The largest amount you could sell right now while losing at most a set share (1%, 3%, 10%). Check it before buying a large position.'),
            array('exit-depth', 'Exit depth', 'The SOL or USDC side of a pool compared with the market cap: the most that sellers could be paid. Under 10% is thin.'),
            array('market-cap', 'Market cap and FDV', 'Market cap is the price times the tokens in circulation. FDV (fully diluted value) counts every token that will ever exist.'),
            array('sandwich', 'Sandwich bot', 'A bot that buys just before your trade and sells just after it, so you pay a worse price and the bot keeps the difference. A low slippage limit limits what it can take.'),
            array('priority-fee', 'Network and priority fee', 'What you pay Solana to process your transaction. A priority fee makes it land faster when the network is busy. Usually fractions of a cent.'),
            array('jupiter', 'Jupiter', 'The service that finds the cheapest path for a swap across all Solana pools. Tolltale gets its quotes and swap transactions from Jupiter.'),
            array('wallet', 'Wallet and signing', 'Your wallet (Phantom, Solflare, Backpack) holds your tokens. Signing means approving a transaction in the wallet. Nothing moves without it.'),
            array('tolltale-wallet', 'Tolltale wallet', 'A Solana wallet made in your browser in one click from the Connect button. The key stays in this browser; download its backup file so you never lose access.'),
            array('demo', 'Demo mode', 'Practice trading with test money: 10 SOL and 1,000 USDC per account. Swaps use live prices and real costs, but nothing is sent to Solana. Switch it on in your profile.'),
            array('paper-bot', 'Paper bot', 'A strategy from the backtester run forward on your demo account: it trades on each new 4 hour candle at a live Jupiter quote with the real toll, using test money.'),
            array('stop-loss', 'Stop-loss and trailing stop', 'An order that sells if the price falls to a level you pick. A trailing stop moves that level up as the price rises.'),
            array('jito', 'Jito', 'The block engine most Solana validators run. Sending a swap through it keeps it off the public path to the validator, and a failed swap does not land and costs nothing.'),
            array('simulation', 'Simulation', 'Running a transaction against the current state of Solana without sending it, to see if it would succeed. Tolltale does this before you sign.'),
            array('perp', 'Perpetual (perp)', 'A futures contract with no end date that tracks a token\'s price, traded on exchanges. You can bet on a fall by going short.'),
            array('funding', 'Funding rate', 'A fee perp traders pay each other every few hours to keep the perp close to the real price. Positive: buyers pay sellers.'),
            array('apr', 'APR', 'A rate expressed per year. 10% APR on $1,000 is about $100 a year, or about 27 cents a day.'),
            array('basis', 'Basis', 'The gap between a perp\'s price and the real price of the token.'),
            array('premium', 'Premium and discount', 'How far a stock token trades above (premium) or below (discount) the real share price.'),
            array('multiplier', 'Multiplier', 'Some stock tokens represent slightly more than one share after dividends. Tolltale reads the multiplier from the token itself.'),
            array('lp', 'Liquidity provider (LP)', 'Someone who puts tokens into a pool and earns a share of the trading fees.'),
            array('il', 'Impermanent loss', 'What a liquidity provider loses compared with simply holding, when the two tokens\' prices move apart.'),
            array('bonding-curve', 'Bonding curve and graduation', 'How many new tokens launch: the price rises as people buy along a curve. When the curve fills (100%), the token graduates to a normal pool.'),
            array('volatility', 'Volatility', 'How much a price usually moves. ATR (average true range) is the typical move in one period.'),
            array('var', 'Value at risk (VaR)', 'A loss you should not exceed on most days. A one-day 99% VaR of $3,000 means only about 1 day in 100 should be worse.'),
            array('correlation', 'Correlation and beta', 'Correlation says whether two tokens move together (1) or not (0). Beta says how much a token moves when SOL moves 1%.'),
            array('stablecoin', 'Stablecoin and depeg', 'A token meant to stay at $1 (USDC, USDT). A depeg is when it slips below that.'),
            array('limit-order', 'Limit order', 'An order to sell (or buy) only at a set price or better. It waits until the market reaches it.'),
            array('tranche', 'Tranche', 'One piece of a large order split into smaller ones, so each piece moves the price less.'),
            array('authority', 'Mint and freeze authority', 'Powers a token\'s creator can keep: printing more tokens (mint) or locking holders\' tokens (freeze). Most memecoins should have neither.'),
            array('blink', 'Blink', 'A link that shows a Solana action (like buy buttons) wherever links unfurl, such as on X.'),
        );
    }
}
