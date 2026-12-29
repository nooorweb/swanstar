import asyncio
import websockets

async def test():
    async with websockets.connect('wss://bigstarvoice.online/ws/game-win') as ws:
        msg = await ws.recv()
        print('MSG:', msg)
        try:
            msg2 = await asyncio.wait_for(ws.recv(), timeout=2.0)
            print('MSG2:', msg2)
        except:
            pass

asyncio.run(test())
